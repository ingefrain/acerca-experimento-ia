<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookingRequest;
use App\Models\Organization;
use App\Services\AgendaSetupService;
use App\Services\AppointmentAvailabilityService;
use App\Services\AppointmentBookingService;
use App\Services\AppointmentCustomerConfirmation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function show(Request $request, string $organizationSlug, AppointmentAvailabilityService $availability, AgendaSetupService $setup)
    {
        $organization = $this->organization($organizationSlug);
        if (! $setup->status($organization)['ready']) {
            return response()->view('booking.unavailable', ['organization' => $organization, 'configurationUnavailable' => true])
                ->header('Cache-Control', 'private, no-store');
        }
        $selection = $request->validate([
            'branch_id' => ['nullable', 'integer'], 'service_id' => ['nullable', 'integer'],
            'staff_member_id' => ['nullable', 'integer'], 'date' => ['nullable', 'date_format:Y-m-d'], 'time' => ['nullable', 'date_format:H:i'],
        ]);
        if ($request->boolean('refresh')) {
            unset($selection['time']);
        }
        $branches = $organization->branches()->where('is_active', true)->orderBy('name')->get();
        $branchId = empty($selection['branch_id']) ? null : (int) $selection['branch_id'];
        if (! $branchId && $branches->count() === 1) {
            $branchId = $branches->first()->id;
        }
        abort_if($branchId && ! $branches->contains('id', $branchId), 404);
        $selection['branch_id'] = $branchId;
        $services = $organization->services()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId, fn ($q) => $q->orWhere('branch_id', $branchId)))
            ->orderBy('name')->get();
        $service = empty($selection['service_id']) ? null : $services->firstWhere('id', $selection['service_id']);
        abort_if(! empty($selection['service_id']) && ! $service, 404);
        $professionals = collect();
        $staff = null;
        $slots = [];
        $step = 1;
        if ($service && ($branches->count() <= 1 || $branchId)) {
            $selection['date'] = $selection['date'] ?? $availability->now()->toDateString();
            try {
                $byTime = $availability->slotsByProfessional($organization->id, $service->id, $branchId, $selection['date']);
            } catch (ValidationException $exception) {
                return redirect()->route('booking.show', ['organizationSlug' => $organization->slug, 'branch_id' => $branchId, 'service_id' => $service->id])
                    ->withErrors($exception->errors());
            }
            $slots = array_keys($byTime);
            $step = 2;
            if (! empty($selection['time']) && isset($byTime[$selection['time']])) {
                $professionals = collect($byTime[$selection['time']]);
                $step = 3;
                if (! empty($selection['staff_member_id'])) {
                    $staff = $professionals->firstWhere('id', $selection['staff_member_id']);
                    // Never silently replace a previously selected professional.
                    if (! $staff) {
                        unset($selection['staff_member_id']);
                        $request->session()->flash('booking_availability_message', 'El profesional seleccionado ya no está disponible. Elige nuevamente.');
                    }
                } elseif ($professionals->count() === 1 && ! $request->boolean('choose_staff')) {
                    $staff = $professionals->first();
                }
                if ($staff) {
                    $selection['staff_member_id'] = $staff->id;
                    $step = 4;
                }
            } else {
                unset($selection['time'], $selection['staff_member_id']);
            }
        }

        return response()->view('booking.flow', compact('organization', 'branches', 'branchId', 'services', 'service', 'professionals', 'staff', 'slots', 'step', 'selection') + [
            'today' => $availability->now()->toDateString(),
            'lastDate' => $availability->now()->addDays(config('acerca.booking_horizon_days'))->toDateString(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function review(BookingRequest $request, string $organizationSlug, AppointmentAvailabilityService $availability)
    {
        $organization = $this->organization($organizationSlug);
        $data = $request->validated();
        $branchId = empty($data['branch_id']) ? null : (int) $data['branch_id'];
        try {
            [, $service, $staff] = $availability->context($organization->id, (int) $data['service_id'], (int) $data['staff_member_id'], $branchId);
            if (! in_array($data['time'], $availability->slots($organization->id, $service->id, $staff->id, $branchId, $data['date']), true)) {
                throw ValidationException::withMessages(['time' => 'Ese horario ya no está disponible. Selecciona otro horario.']);
            }
        } catch (ValidationException $exception) {
            return $this->invalidBooking($organization, $request, $exception);
        }

        return response()->view('booking.review', compact('organization', 'service', 'staff', 'data') + [
            'branch' => $branchId ? $organization->branches()->findOrFail($branchId) : null,
            'start' => $availability->localStart($data['date'], $data['time']),
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function slots(Request $request, string $organizationSlug, AppointmentAvailabilityService $availability)
    {
        $organization = $this->organization($organizationSlug);
        $data = $request->validate(['service_id' => ['required', 'integer'],
            'branch_id' => ['nullable', 'integer'], 'date' => ['required', 'date_format:Y-m-d']]);
        $slots = array_keys($availability->slotsByProfessional($organization->id, (int) $data['service_id'],
            empty($data['branch_id']) ? null : (int) $data['branch_id'], $data['date']));

        return response()->json(['slots' => $slots])->header('Cache-Control', 'private, no-store');
    }

    public function verify(string $organizationSlug, string $reference, string $token, AppointmentCustomerConfirmation $confirmation)
    {
        $organization = $this->organization($organizationSlug);
        $result = $confirmation->verify($organization, $reference, $token);

        return response()->view('booking.verified', ['organization' => $organization] + $result,
            $result['result'] === 'invalid' ? 404 : ($result['result'] === 'expired' ? 410 : 200))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(BookingRequest $request, string $organizationSlug, AppointmentBookingService $booking)
    {
        $organization = $this->organization($organizationSlug);
        try {
            $appointment = $booking->book($organization->id, $request->validated());
        } catch (ValidationException $exception) {
            return $this->invalidBooking($organization, $request, $exception);
        }

        return redirect()->route('booking.confirmation', [$organization->slug, $appointment->public_reference]);
    }

    public function confirmation(string $organizationSlug, string $reference)
    {
        $organization = $this->organization($organizationSlug);
        $appointment = $organization->appointments()->where('public_reference', $reference)->with(['service', 'staffMember', 'branch'])->firstOrFail();

        return response()->view('booking.confirmation', compact('organization', 'appointment'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    private function organization(string $slug): Organization
    {
        return Organization::where('slug', $slug)->where('is_active', true)->firstOrFail();
    }

    private function invalidBooking(Organization $organization, BookingRequest $request, ValidationException $exception)
    {
        // Drop stale time, retain only selection in the URL; customer fields use flash input.
        $selection = $request->only(['branch_id', 'service_id', 'staff_member_id', 'date']);
        if (! isset($exception->errors()['time'])) {
            $selection = [];
        }

        return redirect()->route('booking.show', ['organizationSlug' => $organization->slug] + $selection)
            ->withErrors($exception->errors())->withInput($request->safe()->all());
    }
}

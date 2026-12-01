<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateAppointmentStatusRequest;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Service;
use App\Models\StaffMember;
use App\Services\AppointmentAvailabilityService;
use App\Services\AppointmentBookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->query->has('date')) {
            $request->query->set('date', CarbonImmutable::now(config('acerca.timezone'))->toDateString());
        }

        return view('admin.agenda.appointments.index', $this->options() + [
            'appointments' => $this->filtered($request)->orderByDesc('starts_at')->orderByDesc('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function show(Appointment $appointment)
    {
        return view('admin.agenda.appointments.show', ['appointment' => $appointment->load(['organization', 'branch', 'service', 'staffMember'])]);
    }

    public function status(UpdateAppointmentStatusRequest $request, Appointment $appointment, AppointmentBookingService $booking)
    {
        $data = $request->validated();
        $booking->changeStatus($appointment, $data['status']);

        return back()->with('status', 'Estado de la cita actualizado.');
    }

    public function calendar(Request $request, AppointmentAvailabilityService $availability)
    {
        $request->validate(['week' => ['nullable', 'date_format:Y-m-d']]);
        $start = ($request->filled('week') ? CarbonImmutable::parse($request->string('week')->toString(), config('acerca.timezone')) : $availability->now())->startOfWeek();
        $appointments = $this->filtered($request)->where('starts_at', '>=', $start->utc())
            ->where('starts_at', '<', $start->addWeek()->utc())->orderBy('starts_at')->get()
            ->groupBy(fn ($item) => $item->starts_at->setTimezone(config('acerca.timezone'))->toDateString());

        return view('admin.agenda.appointments.calendar', $this->options() + compact('appointments', 'start'));
    }

    private function filtered(Request $request)
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'], 'status' => ['nullable', Rule::in(array_keys(Appointment::STATUSES))],
            'organization_id' => ['nullable', 'integer'], 'branch_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'], 'staff_member_id' => ['nullable', 'integer'],
            'customer' => ['nullable', 'string', 'max:255'],
        ]);
        $query = Appointment::with(['organization', 'branch', 'service', 'staffMember']);
        foreach (['status', 'organization_id', 'branch_id', 'service_id', 'staff_member_id'] as $key) {
            $query->when(! empty($filters[$key]), fn ($q) => $q->where($key, $filters[$key]));
        }
        if (! empty($filters['date'])) {
            $day = CarbonImmutable::parse($filters['date'], config('acerca.timezone'))->startOfDay();
            $query->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc());
        }
        if (! empty($filters['customer'])) {
            $query->whereRaw('LOWER(customer_name) LIKE ?', ['%'.mb_strtolower($filters['customer']).'%']);
        }

        return $query;
    }

    private function options(): array
    {
        return [
            'organizations' => Organization::orderBy('name')->get(), 'branches' => Branch::with('organization')->orderBy('name')->get(),
            'services' => Service::orderBy('name')->get(), 'staffMembers' => StaffMember::orderBy('name')->get(),
        ];
    }
}

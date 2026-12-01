<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAgendaResourceRequest;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Service;
use App\Models\StaffMember;
use App\Services\AdminAgendaOrganization;
use App\Services\AgendaConfigurationService;
use App\Services\AgendaSetupNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

abstract class AgendaResourceController extends Controller
{
    abstract protected function kind(): string;

    protected function model(): string
    {
        return $this->kind() === 'services' ? Service::class : StaffMember::class;
    }

    protected function relation(): string
    {
        return $this->kind() === 'services' ? 'staffMembers' : 'services';
    }

    public function index(Request $request, AdminAgendaOrganization $selection): View
    {
        $organization = $selection->resolve($request);

        return view('admin.agenda.resources.index', [
            'kind' => $this->kind(),
            'organization' => $organization,
            'records' => $this->model()::with(['organization', 'branch', $this->relation()])
                ->when($organization, fn ($query) => $query->where('organization_id', $organization->id))
                ->orderBy('name')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(Request $request, AdminAgendaOrganization $selection): View
    {
        $organization = $selection->resolve($request);
        $resource = new ($this->model());
        if ($organization) {
            $resource->organization_id = $organization->id;
        }

        return $this->form($resource, $organization);
    }

    public function edit(int $id): View
    {
        $resource = $this->model()::findOrFail($id);

        return $this->form($resource, $resource->organization);
    }

    public function store(SaveAgendaResourceRequest $request, AgendaConfigurationService $agenda): RedirectResponse
    {
        $navigation = app(AgendaSetupNavigation::class);
        $context = $navigation->context($request, Organization::findOrFail($request->validated('organization_id')));
        $resource = $agenda->saveResource(new ($this->model()), $request->validated());
        if ($context) {
            if ($resource instanceof StaffMember) {
                $context['staff_member_id'] = $resource->id;
                $context['branch_id'] = $resource->branch_id ?? $context['branch_id'];
            }

            return $navigation->redirect($context, 'Registro creado.');
        }

        return redirect()->route('admin.'.$this->kind().'.show', [$resource, 'organization_id' => $resource->organization_id])->with('status', 'Registro creado.');
    }

    public function update(SaveAgendaResourceRequest $request, int $id, AgendaConfigurationService $agenda): RedirectResponse
    {
        $resource = $this->model()::findOrFail($id);
        $navigation = app(AgendaSetupNavigation::class);
        $context = $navigation->context($request, $resource->organization);
        $resource = $agenda->saveResource($resource, $request->validated());
        $message = 'Registro actualizado.';
        if ($resource instanceof StaffMember && ! $resource->is_active) {
            $manual = $resource->appointments()->where('cancellation_reason', 'Profesional ya no disponible')
                ->whereIn('cancellation_notice_status', ['manual', 'failed'])->count();
            $message = 'Registro actualizado. '.$manual.' citas requieren seguimiento manual; las cancelaciones permanecen en el historial.';
        }
        if ($context) {
            if ($resource instanceof StaffMember && (int) $context['staff_member_id'] === $resource->id && $resource->branch_id) {
                $context['branch_id'] = $resource->branch_id;
            }

            return $navigation->redirect($context, $message);
        }

        return redirect()->route('admin.'.$this->kind().'.show', [$resource, 'organization_id' => $resource->organization_id])->with('status', $message);
    }

    public function toggle(Request $request, int $id, AgendaConfigurationService $agenda): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $resource = $this->model()::findOrFail($id);
        $navigation = app(AgendaSetupNavigation::class);
        $context = $navigation->context($request, $resource->organization);
        $data = $resource instanceof StaffMember ? $request->validate([
            'is_active' => ['required', 'boolean'], 'confirm_cancellations' => ['sometimes', 'boolean'],
            'expected_future_count' => ['sometimes', 'integer', 'min:0'],
        ]) : [];
        $agenda->toggle($resource, $data);
        $message = 'Estado actualizado. Las citas existentes se conservan.';
        if ($resource instanceof StaffMember && ! $resource->is_active) {
            $manual = $resource->appointments()->where('cancellation_reason', 'Profesional ya no disponible')
                ->whereIn('cancellation_notice_status', ['manual', 'failed'])->count();
            $message = 'Profesional desactivado. Las citas futuras se cancelaron y permanecen en el historial. '.$manual.' citas requieren seguimiento manual.';
        }
        if ($request->expectsJson()) {
            return response()->json(['is_active' => (bool) $resource->is_active, 'message' => $message]);
        }
        if ($context) {
            return $navigation->redirect($context, $message);
        }

        return back()->with('status', $message);
    }

    public function show(int $id): View
    {
        $resource = $this->model()::with(['organization', 'branch', $this->relation()])->findOrFail($id);
        if ($resource instanceof StaffMember) {
            $resource->load(['workingHours' => fn ($q) => $q->with('branch')->orderBy('day_of_week')->orderBy('start_time'),
                'scheduleBlocks' => fn ($q) => $q->where('ends_at', '>', now())->orderBy('starts_at')]);
        }

        return view('admin.agenda.resources.show', [
            'kind' => $this->kind(), 'record' => $resource,
            'branches' => $resource->organization->branches()->orderBy('name')->get(),
        ]);
    }

    private function form(Service|StaffMember $resource, ?Organization $organization = null): View
    {
        $resource->load($this->relation());

        return view('admin.agenda.resources.form', [
            'kind' => $this->kind(), 'record' => $resource,
            'organization' => $organization,
            'organizations' => Organization::orderBy('name')->get(),
            'branches' => Branch::with('organization')->orderBy('name')->get(),
            'options' => ($resource instanceof Service ? StaffMember::query() : Service::query())->with(['organization', 'branch'])->orderBy('name')->get(),
            'assigned' => $resource->{$this->relation()}->modelKeys(),
        ]);
    }
}

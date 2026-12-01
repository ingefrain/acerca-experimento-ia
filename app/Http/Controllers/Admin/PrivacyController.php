<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalPrivacyActionRequest;
use App\Http\Requests\StorePrivacyRequest;
use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\PrivacyRequest;
use App\Models\User;
use App\Services\LegalDocumentService;
use App\Services\PrivacyAccess;
use App\Tenancy\OrganizationContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PrivacyController extends Controller
{
    public function show(OrganizationContext $context, LegalDocumentService $legal)
    {
        return view('admin.privacy.account', ['organization' => $context->organization,
            'globalDocuments' => $legal->documents(), 'currentDocuments' => $legal->documents($context->organization),
            'requests' => PrivacyRequest::where('user_id', $context->user->id)->latest('requested_at')->paginate(10),
            'acceptedIds' => LegalAcceptance::where('user_id', $context->user->id)->where('kind', 'contractual_acceptance')->pluck('document_id'),
        ]);
    }

    public function store(StorePrivacyRequest $request, OrganizationContext $context)
    {
        $data = $request->validated();
        if ($data['target'] === 'organization' && ! $context->organization) {
            throw ValidationException::withMessages(['target' => 'Selecciona una organización activa en Mi cuenta.']);
        }
        PrivacyRequest::create(['user_id' => $context->user->id,
            'organization_id' => $data['target'] === 'organization' ? $context->id() : null,
            'requester_name' => $context->user->name, 'requester_email' => $context->user->email,
            'type' => $data['type'], 'description' => $data['description'], 'status' => 'received', 'requested_at' => now()]);

        return back()->with('success', 'Solicitud recibida. Se revisará tu identidad y el alcance; no se han eliminado datos.');
    }

    public function index()
    {
        return view('admin.privacy.index', ['requests' => PrivacyRequest::latest('requested_at')->paginate(20)]);
    }

    public function update(LegalPrivacyActionRequest $request, PrivacyRequest $privacyRequest, OrganizationContext $context, PrivacyAccess $access)
    {
        if (! $context->user->is_super_admin) {
            abort_unless($privacyRequest->organization_id === $context->id() && $context->organization, 404);
            $access->authorize($context->organization);
        }
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(PrivacyRequest::STATUSES))],
            'resolution_notes' => ['nullable', 'string', 'max:3000'], 'organization_id' => ['prohibited'], 'user_id' => ['prohibited']]);
        if (in_array($data['status'], ['approved', 'partially_approved', 'rejected', 'completed'], true) && blank($data['resolution_notes'] ?? null)) {
            throw ValidationException::withMessages(['resolution_notes' => 'Explica la resolución antes de cerrar o aprobar la solicitud.']);
        }
        $privacyRequest->update($data + ['resolved_at' => in_array($data['status'], ['completed', 'rejected'], true) ? ($privacyRequest->resolved_at ?? now()) : null]);

        return back()->with('success', 'Solicitud actualizada. El estado no ejecuta borrado ni modifica datos del solicitante.');
    }

    public function accept(LegalPrivacyActionRequest $request, LegalDocument $document, LegalDocumentService $legal, OrganizationContext $context)
    {
        $request->validate(['confirm' => ['accepted'], 'kind' => ['prohibited'], 'user_id' => ['prohibited'], 'organization_id' => ['prohibited'], 'metadata' => ['prohibited']]);
        $organization = $document->organization_id ? $context->organization : null;
        $legal->record($document, $context->user, $organization, 'contractual_acceptance', 'privacy_center');

        return back()->with('success', 'Aceptación de esta versión de términos registrada.');
    }

    public function close(LegalPrivacyActionRequest $request, OrganizationContext $context)
    {
        $request->validate(['confirm' => ['accepted'], 'password' => ['required', 'current_password']]);
        DB::transaction(function () use ($context) {
            // Lock all active internal users to serialize simultaneous last-admin closures.
            $admins = User::where('is_super_admin', true)->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
            if ($context->user->is_super_admin && $admins->count() <= 1) {
                throw ValidationException::withMessages(['confirm' => 'Asigna otro administrador interno activo antes de cerrar esta cuenta.']);
            }
            $context->user->forceFill(['is_active' => false, 'remember_token' => null])->save();
        });
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Cuenta cerrada. Las suscripciones y los registros conservados no se han eliminado.');
    }
}

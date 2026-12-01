<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLegalDocumentRequest;
use App\Models\LegalDocument;
use App\Models\Organization;
use App\Models\PrivacyRequest;
use App\Services\LegalDocumentService;

class LegalDocumentController extends Controller
{
    public function index(?Organization $organization = null)
    {
        $sourceDocument = null;
        if (request()->filled('from')) {
            $sourceDocument = LegalDocument::whereKey(request()->integer('from'))
                ->where('organization_id', $organization?->id)->where('status', 'archived')
                ->when($organization, fn ($query) => $query->where('type', 'privacy_notice'))->firstOrFail();
            $sourceDocument = clone $sourceDocument;
            $sourceDocument->version = (LegalDocument::where('organization_id', $organization?->id)
                ->where('type', $sourceDocument->type)->max('version') ?? 0) + 1;
            $sourceDocument->effective_at = now();
        }
        if (request()->boolean('archived')) {
            return view('admin.legal.archive', [
                'organization' => $organization,
                'documents' => LegalDocument::where('organization_id', $organization?->id)
                    ->when($organization, fn ($query) => $query->where('type', 'privacy_notice'))
                    ->where('status', 'archived')->orderBy('type')->orderByDesc('version')->paginate(20)->withQueryString(),
            ]);
        }
        if ($organization) {
            $notices = LegalDocument::where('organization_id', $organization->id)->where('type', 'privacy_notice');
            $currentNotice = app(LegalDocumentService::class)->current('privacy_notice', $organization);
            if ($currentNotice?->organization_id !== $organization->id) $currentNotice = null;
            return view('admin.legal.organization-privacy', [
                'organization'=>$organization, 'currentNotice'=>$currentNotice, 'sourceDocument'=>$sourceDocument,
                'pendingNotice'=>(clone $notices)->where('status','published')->where('effective_at','>',now())->orderBy('effective_at')->first(),
                'privacyRequests'=>PrivacyRequest::where('organization_id',$organization->id)->latest('requested_at')->paginate(10,['*'],'requests_page'),
                'draftDocument'=>$sourceDocument ? null : (clone $notices)->where('status','draft')->orderByDesc('version')->first(),
                'nextVersion'=>((clone $notices)->max('version') ?? 0) + 1,
                'documents'=>(clone $notices)->where('status','published')->orderByDesc('version')->paginate(10),
            ]);
        }
        return view('admin.legal.index', ['organization' => $organization, 'sourceDocument' => $sourceDocument,
            'documents' => LegalDocument::where('organization_id', $organization?->id)->where('status', '!=', 'archived')->orderBy('type')->orderByDesc('version')->paginate(20),
            'currentDocuments' => app(LegalDocumentService::class)->documents($organization),
            'privacyRequests' => PrivacyRequest::where('organization_id', $organization?->id)->latest('requested_at')->paginate(10, ['*'], 'requests_page'),
        ]);
    }

    public function store(StoreLegalDocumentRequest $request, LegalDocumentService $legal, ?Organization $organization = null)
    {
        $legal->create($request->validated(), $request->user(), $organization);

        $redirect = back()->with('success', $organization ? 'Borrador guardado.' : 'Borrador creado. Revisa el contenido antes de publicarlo.');
        if ($organization) {
            $redirect->with('privacy_draft_saved', true);
        }

        return $redirect;
    }

    public function update(StoreLegalDocumentRequest $request, LegalDocument $document, LegalDocumentService $legal, ?Organization $organization = null)
    {
        abort_unless($document->organization_id === $organization?->id, 404);
        abort_if($organization && $document->type !== 'privacy_notice', 403);
        $legal->updateDraft($document, $request->validated());

        $redirect = back()->with('success', $organization ? 'Borrador guardado.' : 'Borrador actualizado.');
        if ($organization) {
            $redirect->with('privacy_draft_saved', true);
        }

        return $redirect;
    }

    public function updateOrganization(StoreLegalDocumentRequest $request, Organization $organization, LegalDocument $document, LegalDocumentService $legal)
    {
        return $this->update($request, $document, $legal, $organization);
    }

    public function publish(LegalDocument $document, LegalDocumentService $legal, ?Organization $organization = null)
    {
        abort_unless($document->organization_id === $organization?->id, 404);
        abort_if($organization && $document->type !== 'privacy_notice', 403);
        if ($organization) {
            request()->validate(['reviewed' => ['accepted']]);
        }
        $legal->publish($document);

        return back()->with('success', 'Versión publicada. Se conservan las versiones anteriores.');
    }

    public function publishOrganization(Organization $organization, LegalDocument $document, LegalDocumentService $legal)
    {
        return $this->publish($document, $legal, $organization);
    }

    public function archiveOrganization(Organization $organization, LegalDocument $document)
    {
        return $this->archive($document, $organization);
    }

    public function archive(LegalDocument $document, ?Organization $organization = null)
    {
        abort_unless($document->organization_id === $organization?->id, 404);
        abort_if($organization && $document->type !== 'privacy_notice', 403);
        if ($document->status !== 'archived') {
            $document->update(['status' => 'archived']);
        }

        return back()->with('success', 'Documento archivado. Revisa cuál queda vigente como fallback.');
    }
}

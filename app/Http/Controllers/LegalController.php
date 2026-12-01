<?php

namespace App\Http\Controllers;

use App\Models\LegalDocument;
use App\Models\Organization;
use App\Services\LegalDocumentService;

class LegalController extends Controller
{
    public function global(string $documentType, LegalDocumentService $legal)
    {
        return $this->page($documentType, $legal);
    }

    public function organization(string $organizationSlug, string $documentType, LegalDocumentService $legal)
    {
        return $this->page($documentType, $legal, Organization::where('slug', $organizationSlug)->firstOrFail());
    }

    private function page(string $path, LegalDocumentService $legal, ?Organization $organization = null)
    {
        $type = array_search($path, LegalDocument::PATHS, true);
        abort_unless($type, 404);
        $document = $legal->current($type, $organization);

        return response()->view('legal.show', compact('document', 'organization', 'type'), $document ? 200 : 404);
    }
}

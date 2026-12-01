<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveMicrositeLinkRequest;
use App\Models\Microsite;
use App\Models\MicrositeLink;
use Illuminate\Http\RedirectResponse;

class MicrositeLinkController extends Controller
{
    public function store(SaveMicrositeLinkRequest $request, Microsite $microsite): RedirectResponse
    {
        $microsite->links()->create($request->validated());

        return back()->with('status', 'Link agregado.');
    }

    public function update(SaveMicrositeLinkRequest $request, Microsite $microsite, MicrositeLink $link): RedirectResponse
    {
        $this->ownedLink($microsite, $link)->update($request->validated());

        return back()->with('status', 'Link actualizado.');
    }

    public function toggle(Microsite $microsite, MicrositeLink $link): RedirectResponse
    {
        $link = $this->ownedLink($microsite, $link);
        $link->update(['is_active' => ! $link->is_active]);

        return back()->with('status', $link->is_active ? 'Link activado.' : 'Link desactivado.');
    }

    private function ownedLink(Microsite $microsite, MicrositeLink $link): MicrositeLink
    {
        return $microsite->links()->findOrFail($link->id);
    }
}

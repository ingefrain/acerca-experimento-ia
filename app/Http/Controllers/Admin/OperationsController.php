<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountActivation;
use App\Models\Organization;
use App\Models\OrganizationFollowup;
use App\Services\AgendaTransaction;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperationsController extends Controller
{
    public function note(Request $request, Organization $organization)
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000'], 'organization_id' => ['prohibited'], 'user_id' => ['prohibited']]);
        $note = $organization->internalNotes()->make($data);
        $note->user_id = $request->user()->id;
        $note->save();

        return redirect()->route('admin.organizations.show', [$organization, 'section' => 'followup'])->with('status', 'Nota interna guardada.')->withFragment('client-notes');
    }

    public function followups(Request $request)
    {
        $data = $request->validate(['organization_id' => ['nullable', 'integer', 'exists:organizations,id'], 'status' => ['nullable', Rule::in(['pending', 'completed', 'due'])]]);
        $query = OrganizationFollowup::with(['organization', 'author', 'completedBy'])->when($data['organization_id'] ?? null, fn ($q, $id) => $q->where('organization_id', $id));
        if (($data['status'] ?? 'pending') === 'completed') {
            $query->whereNotNull('completed_at');
        } else {
            $query->whereNull('completed_at');
            if (($data['status'] ?? null) === 'due') {
                $query->whereDate('due_date', '<=', now(config('acerca.timezone'))->toDateString());
            }
        }

        return view('admin.operations.followups', ['followups' => $query->orderBy('due_date')->orderBy('id')->paginate(20)->withQueryString(), 'organizations' => Organization::select('id', 'name')->orderBy('name')->get()]);
    }

    public function followup(Request $request, Organization $organization)
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000'], 'due_date' => ['required', 'date_format:Y-m-d'],
            'organization_id' => ['prohibited'], 'user_id' => ['prohibited'], 'completed_at' => ['prohibited'], 'completed_by' => ['prohibited']]);
        $followup = $organization->followups()->make($data);
        $followup->user_id = $request->user()->id;
        $followup->save();

        return redirect()->route('admin.organizations.show', [$organization, 'section' => 'followup'])->with('status', 'Seguimiento programado.')->withFragment('client-followups');
    }

    public function complete(Request $request, Organization $organization, int $followup, AgendaTransaction $transaction)
    {
        $request->validate(['organization_id' => ['prohibited'], 'completed_by' => ['prohibited'], 'user_id' => ['prohibited']]);
        $transaction->run($organization->id, function () use ($organization, $followup, $request) {
            $record = $organization->followups()->findOrFail($followup);
            if (! $record->completed_at) {
                $record->forceFill(['completed_at' => now(), 'completed_by' => $request->user()->id])->save();
            }
        });

        return back()->with('status', 'Seguimiento completado.');
    }

    public function activations(Request $request)
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['all', 'valid', 'expired', 'unused', 'used', 'revoked'])], 'organization_id' => ['nullable', 'integer', 'exists:organizations,id']]);
        $query = AccountActivation::whereNotNull('organization_id')->with(['organization', 'user'])->when($data['organization_id'] ?? null, fn ($q, $id) => $q->where('organization_id', $id));
        $status = $data['status'] ?? 'unused';
        if ($status === 'used') {
            $query->whereNotNull('used_at');
        } elseif ($status === 'revoked') {
            $query->whereNotNull('revoked_at');
        } elseif ($status !== 'all') {
            $query->whereNull('used_at')->whereNull('revoked_at');
            if ($status !== 'unused') {
                $query->where('expires_at', $status === 'expired' ? '<=' : '>', now());
            }
        }

        return view('admin.operations.activations', ['activations' => $query->latest('id')->paginate(20)->withQueryString(), 'organizations' => Organization::select('id', 'name')->orderBy('name')->get()]);
    }
}

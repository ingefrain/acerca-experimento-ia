<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportRequest;
use App\Models\SupportRequest;
use App\Services\SupportRequests;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SupportController extends Controller
{
    public function index(Request $request, OrganizationContext $context)
    {
        Gate::authorize('viewAny', SupportRequest::class);
        $query = SupportRequest::with('organization')->latest('id');
        if (! $request->user()->is_super_admin) {
            $query->where('organization_id', $context->id());
            if ($context->role !== 'organization_admin') {
                $query->where('user_id', $request->user()->id);
            }
        }
        $tokenKey = 'support_submission.'.$context->id();
        if (! $request->session()->has($tokenKey)) {
            $request->session()->put($tokenKey, (string) Str::uuid());
        }
        $origin = is_string($request->query('origin')) && isset(SupportRequests::ORIGINS[$request->query('origin')]) ? $request->query('origin') : 'dashboard';

        return view('admin.support.index', ['requests' => $query->paginate(15), 'organization' => $context->organization,
            'submissionToken' => $request->session()->get($tokenKey), 'origin' => $origin]);
    }

    public function store(StoreSupportRequest $request, OrganizationContext $context, SupportRequests $service)
    {
        Gate::authorize('create', SupportRequest::class);
        $key = 'support_submission.'.$context->id();
        $support = $service->submit($context->organization, $request->user(), $request->validated(), $request->session()->get($key));
        $request->session()->forget($key);

        return redirect()->route('admin.support.show', $support->folio)->with('status', 'Solicitud guardada. Folio '.$support->folio.'.');
    }

    public function show(string $folio)
    {
        $support = SupportRequest::where('folio', $folio)->with(['organization', 'user'])->firstOrFail();
        Gate::authorize('view', $support);

        return view('admin.support.show', compact('support'));
    }

    public function status(Request $request, string $folio)
    {
        $support = SupportRequest::where('folio', $folio)->firstOrFail();
        Gate::authorize('update', $support);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(SupportRequest::STATUSES))]]);
        DB::transaction(function () use ($support, $request, $data) {
            $locked = SupportRequest::whereKey($support->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== $data['status']) {
                $locked->update(['status' => $data['status'], 'handled_by' => $request->user()->id, 'status_changed_at' => now()]);
            }
        });

        return redirect()->route('admin.support.show', $support->folio)->with('status', 'Estado actualizado.');
    }
}

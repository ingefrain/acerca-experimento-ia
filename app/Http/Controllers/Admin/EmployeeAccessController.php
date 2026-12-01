<?php

namespace App\Http\Controllers\Admin;

use App\Attendance\EmployeeAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmployeeAccessRequest;
use App\Models\EmployeeAccessGrant;
use App\Tenancy\OrganizationContext;

class EmployeeAccessController extends Controller
{
    public function index(OrganizationContext $context, EmployeeAccess $access)
    {
        return view('admin.employee-access.index', [
            'organization' => $context->organization,
            'grants' => EmployeeAccessGrant::where('organization_id', $context->id())->with('user')->orderBy('id')->paginate(20),
            'candidates' => $access->candidates($context->id())
                ->whereNotIn('id', EmployeeAccessGrant::where('organization_id', $context->id())->select('user_id'))
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(EmployeeAccessRequest $request, OrganizationContext $context, EmployeeAccess $access)
    {
        abort_unless($request->integer('organization_id') === $context->id(), 403);
        $access->propose($request->user(), $context->id(), $request->integer('user_id'));
        return back()->with('success', 'Acceso propuesto. El titular debe aceptarlo desde su sesión.');
    }

    public function update(EmployeeAccessRequest $request, int $grant, OrganizationContext $context, EmployeeAccess $access)
    {
        abort_unless($request->integer('organization_id') === $context->id(), 403);
        $access->change($request->user(), $context->id(), $grant, $request->integer('revision'), $request->string('status')->toString());
        return back()->with('success', 'Concesión actualizada únicamente en '.$context->organization->name.'.');
    }
}

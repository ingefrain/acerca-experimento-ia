<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveMyBusinessRequest;
use App\Tenancy\OrganizationContext;

class MyBusinessController extends Controller
{
    public function show(OrganizationContext $context)
    {
        return view('admin.onboarding.my-business', ['organization' => $context->organization]);
    }

    public function update(SaveMyBusinessRequest $request, OrganizationContext $context)
    {
        $organization = $context->organization;
        $data = $request->validated();
        $organization->update($data);

        return back()->with('status', 'Datos del negocio actualizados.');
    }
}

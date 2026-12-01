<?php

namespace App\Http\Controllers\Employee;

use App\Attendance\EmployeeAccess;
use App\Attendance\EmployeeContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmployeeAccessRequest;
use App\Policies\EmployeeAccessPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PortalController extends Controller
{
    public function home(Request $request, EmployeeContext $context)
    {
        $grant = $context->grant;
        if ($grant->status !== 'pending_acceptance') {
            abort_unless(app(EmployeeAccessPolicy::class)->view($request->user(), $grant), 403);
        }
        return view($grant->status === 'pending_acceptance' ? 'employee.accept' : 'employee.home', compact('grant'));
    }

    public function organizations(Request $request, EmployeeAccess $access)
    {
        return view('employee.organizations', ['grants' => $access->eligible($request->user())->with('organization')->orderBy('organization_id')->get()]);
    }

    public function switch(EmployeeAccessRequest $request, EmployeeAccess $access)
    {
        $grant = $access->eligible($request->user())->where('organization_id', $request->integer('organization_id'))->firstOrFail();
        $request->session()->put('employee_organization_id', $grant->organization_id);
        return redirect()->route('employee.home');
    }

    public function accept(EmployeeAccessRequest $request, int $grant, EmployeeAccess $access, EmployeeContext $context)
    {
        $this->scope($request, $context);
        $access->accept($request->user(), $context->grant->organization_id, $grant,
            $request->integer('revision'), $request->string('current_password')->toString());
        return redirect()->route('employee.home')->with('status', 'Aceptaste tu acceso personal a esta organización.');
    }

    public function security(Request $request, EmployeeContext $context)
    {
        abort_unless(app(EmployeeAccessPolicy::class)->view($request->user(), $context->grant), 403);
        return view('employee.security', ['grant' => $context->grant]);
    }

    public function password(EmployeeAccessRequest $request, EmployeeContext $context, EmployeeAccess $access)
    {
        $this->scope($request, $context);
        $user = $access->changePassword($request->user(), $context->grant->organization_id,
            $request->string('current_password')->toString(), $request->string('password')->toString());
        \App\Identity\AccountCredentials::keepCurrentSession($request,$user);
        return redirect()->route('employee.security')->with('status', 'Contraseña actualizada. Conservas esta sesión; las otras sesiones protegidas deberán iniciar sesión de nuevo.');
    }

    private function scope(EmployeeAccessRequest $request, EmployeeContext $context): void
    {
        abort_unless($request->integer('organization_id') === (int) $context->grant->organization_id, 403);
    }
}

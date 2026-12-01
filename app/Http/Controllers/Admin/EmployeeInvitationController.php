<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\IdentityRequest;
use App\Identity\AccountRecovery;
use App\Identity\EmployeeInvitations;
use App\Identity\EmployeeNumbers;
use App\Models\EmployeeAccessIdentifier;
use App\Models\EmployeeAccessInvitation;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeInvitationController extends Controller
{
    private function scope(IdentityRequest $request, OrganizationContext $context): int
    {
        abort_unless($request->integer('organization_id')===$context->id(),403);
        return $context->id();
    }
    public function index(Request $request, OrganizationContext $context)
    {
        return view('admin.employee-access.invitations',['organization'=>$context->organization,
            'identifiers'=>EmployeeAccessIdentifier::where('organization_id',$context->id())->orderBy('id')->get(),
            'cases'=>\App\Models\AccountRecoveryCase::where('organization_id',$context->id())->where('kind','supervised')->where('status','approved')->get(),
            'invitations'=>EmployeeAccessInvitation::where('organization_id',$context->id())->orderByDesc('id')->paginate(20)]);
    }
    public function company(IdentityRequest $request, OrganizationContext $context, EmployeeNumbers $numbers)
    {
        $numbers->companyCode($request->user(),$this->scope($request,$context),$request->input('company_code'));
        return back()->with('status','Código de empresa guardado.');
    }
    public function invite(IdentityRequest $request, OrganizationContext $context, EmployeeNumbers $numbers, EmployeeInvitations $service)
    {
        $org=$this->scope($request,$context);
        [$inv,$token]=DB::transaction(function () use ($request,$org,$numbers,$service) {
            $id=$request->integer('identifier_id') ?: $numbers->reserve($request->user(),$org,$request->input('employee_number'))->id;
            return $service->issue($request->user(),$org,$id,$request->input('channel'),$request->input('recipient'));
        },3);
        if ($inv->channel==='email') return back()->with('status','Invitación preparada. Consulta el estado de envío; la incorporación sólo se confirma al aceptar.');
        return app(\App\Http\Controllers\IdentityController::class)->issued(route('identity.invitation.show',$token),'Invitación personal',$context->organization);
    }
    public function revoke(IdentityRequest $request, int $invitation, OrganizationContext $context, EmployeeInvitations $service)
    {
        $service->revoke($request->user(),$this->scope($request,$context),$invitation,$request->integer('revision'));
        return back()->with('status','Invitación revocada. El número se conserva.');
    }
    public function recover(IdentityRequest $request, OrganizationContext $context, AccountRecovery $service)
    {
        [$case,$challenge,$token]=$service->supervised($request->user(),$this->scope($request,$context),$request->integer('identifier_id'));
        if (! $token) return back()->with('status','La cuenta requiere recuperación independiente por Acerca. Caso '.$case->id.'. El titular puede aportar su factor personal desde Recuperar acceso.');
        return app(\App\Http\Controllers\IdentityController::class)->issued(route('identity.challenge.show',$token),'Recuperación supervisada',$context->organization);
    }
    public function revokeRecovery(IdentityRequest $request, int $case, OrganizationContext $context, AccountRecovery $service)
    {
        $service->revokeCase($request->user(),$case,$request->integer('revision'),$this->scope($request,$context));
        return back()->with('status','Recuperación revocada. Las credenciales de la cuenta no cambiaron.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\IdentityRequest;
use App\Identity\AccountCredentials;
use App\Identity\AccountRecovery;
use App\Identity\EmployeeInvitations;
use App\Identity\IdentitySupport;
use App\Identity\PersonalIdentity;
use App\Models\AccountRecoveryCase;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class IdentityController extends Controller
{
    public function invitation(Request $request, string $token, EmployeeInvitations $service)
    {
        $invitation=$service->inspect($token);
        $organization=$invitation ? Organization::withoutGlobalScope('tenant')->find($invitation->organization_id) : null;
        return response()->view('identity.invitation',compact('invitation','organization','token'),$invitation ? 200 : 410);
    }
    public function invitationLogin(IdentityRequest $request, string $token, EmployeeInvitations $service)
    {
        abort_unless($service->inspect($token),410);
        $request->session()->put('identity_invitation_token',Crypt::encryptString($token));
        return redirect()->route($request->user() ? 'identity.invitation.resume' : 'login');
    }
    public function resume(Request $request)
    {
        $value=$request->session()->pull('identity_invitation_token'); abort_unless($value,410);
        return redirect()->route('identity.invitation.show',Crypt::decryptString($value));
    }
    public function accept(IdentityRequest $request, string $token, EmployeeInvitations $service)
    {
        abort_if(($request->input('mode')==='existing') !== (bool)$request->user(),403);
        $user=$service->consume($token,$request->user(),$request->validated());
        Auth::login($user); AccountCredentials::keepCurrentSession($request,$user);
        $request->session()->forget(['identity_invitation_token','employee_organization_id']);
        return redirect()->route('employee.home')->with('status','Aceptaste tu incorporación. Tu cuenta conserva sus otros accesos.');
    }
    public function account(Request $request)
    {
        return view('identity.account',['contacts'=>\App\Models\UserContactPoint::where('user_id',$request->user()->id)->get()->keyBy('kind')]);
    }
    public function contact(IdentityRequest $request, PersonalIdentity $identity)
    {
        $identity->contacts($request->user(),$request->input('current_password'),$request->safe()->only(['phone','role_email']));
        return back()->with('status','Contacto actualizado. Estos datos no permiten recuperar tu cuenta.');
    }
    public function username(IdentityRequest $request, PersonalIdentity $identity)
    {
        $identity->chooseUsername($request->user(),$request->input('current_password'),$request->input('username'));
        return back()->with('status','Nombre de usuario guardado.');
    }
    public function email(IdentityRequest $request, PersonalIdentity $identity)
    {
        $identity->requestEmail($request->user(),$request->input('current_password'),$request->input('email'));
        return back()->with('status','Si la dirección puede utilizarse, recibirás un enlace de verificación. Tu correo actual no cambia hasta confirmar.');
    }
    public function codes(IdentityRequest $request, AccountRecovery $recovery)
    {
        return view('identity.codes',['codes'=>$recovery->codes($request->user(),$request->input('current_password'))]);
    }
    public function password(IdentityRequest $request)
    {
        $user=DB::transaction(function () use ($request) {
            $user=\App\Models\User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            IdentitySupport::active($user); IdentitySupport::password($user,$request->input('current_password'));
            app(AccountCredentials::class)->rotate($user,$request->input('password'));
            IdentitySupport::audit('password_changed',$user->id,$user->id);
            return $user;
        },3);
        AccountCredentials::keepCurrentSession($request,$user);
        return back()->with('status','Contraseña actualizada. Conservas esta sesión; las demás deberán iniciar sesión de nuevo.');
    }
    public function recovery() { return view('identity.recover'); }
    public function recoveryEmail(IdentityRequest $request, AccountRecovery $service)
    {
        $service->email($request->input('email'));
        return back()->with('status','Si la cuenta puede utilizar este correo personal verificado, recibirás un enlace temporal.');
    }
    public function recoveryCode(IdentityRequest $request, AccountRecovery $service)
    {
        $service->resetCode($request->input('username'),$request->input('recovery_code'),$request->input('password'));
        return $this->recovered($request);
    }
    public function challenge(string $token, AccountRecovery $service)
    {
        $challenge=$service->inspect($token);
        return response()->view('identity.challenge',compact('challenge','token'),$challenge ? 200 : 410);
    }
    public function consumeChallenge(IdentityRequest $request, string $token, AccountRecovery $service, PersonalIdentity $identity)
    {
        $challenge=$service->inspect($token); abort_unless($challenge,410);
        if ($request->input('purpose')==='verify_email') {
            abort_unless($request->user(),401);
            $user=$identity->verifyEmail($request->user(),$token);
            AccountCredentials::keepCurrentSession($request,$user);
            return redirect()->route('identity.account')->with('status','Correo personal verificado. Las otras sesiones y enlaces de recuperación anteriores fueron revocados.');
        }
        $service->reset($token,$request->input('password'));
        return $this->recovered($request);
    }
    private function recovered(Request $request)
    {
        Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
        return redirect()->route('login')->with('status','Contraseña actualizada. Inicia sesión y genera nuevos códigos personales.');
    }
    public function reviews(Request $request, AccountRecovery $recovery)
    {
        $recovery->reviewer($request->user());
        return view('identity.reviews',['cases'=>AccountRecoveryCase::where('kind','independent')->whereIn('status',['needs_independent_evidence','verified','approved'])->orderByDesc('id')->paginate(20)]);
    }
    public function prove(IdentityRequest $request, int $case, AccountRecovery $recovery)
    {
        // A public factor form; the reviewer never enters or sees the holder's code.
        $recovery->proveCase($case,$request->input('recovery_code'));
        return back()->with('status','Evidencia comprobada. La revisión independiente continúa.');
    }
    public function proofForm() { return view('identity.proof'); }
    public function review(IdentityRequest $request, int $case, AccountRecovery $recovery)
    {
        [$record,$challenge,$token]=$recovery->review($request->user(),$case,$request->integer('revision'),$request->input('current_password'));
        if (! $token) return back()->with('status','Primera revisión registrada. Se necesita otro revisor independiente.');
        return $this->issued(route('identity.challenge.show',$token),'Recuperación supervisada',null);
    }
    public function revokeReview(IdentityRequest $request, int $case, AccountRecovery $recovery)
    {
        $recovery->revokeCase($request->user(),$case,$request->integer('revision'),null,$request->input('current_password'));
        return back()->with('status','Caso y enlace de recuperación revocados.');
    }
    public function issued(string $url, string $title, ?Organization $organization)
    {
        return view('identity.issued',['url'=>$url,'title'=>$title,'organization'=>$organization,
            'qr'=>'data:image/png;base64,'.base64_encode(app(\App\Services\SmartLinkQrService::class)->png($url))]);
    }
}

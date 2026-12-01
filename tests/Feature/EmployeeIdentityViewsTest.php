<?php

namespace Tests\Feature;

use App\Identity\{AccountRecovery,EmployeePortalBranding};
use App\Models\{AccountRecoveryCase,EmployeeAccessIdentifier,LoyaltyProgram};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesEmployeeIdentity;
use Tests\TestCase;

class EmployeeIdentityViewsTest extends TestCase
{
    use CreatesEmployeeIdentity, RefreshDatabase;

    public function test_guest_login_invitation_and_recovery_views_are_private_and_explicit(): void
    {
        $this->identityFixtures();
        [$inv,$token]=$this->invitation(number:'00024');
        $this->preview('login',$this->get('/login?mode=employee_number')->assertOk()->assertSee('company_code',false)->assertSee('employee_number',false));
        $response=$this->get(route('identity.invitation.show',$token))->assertOk()->assertSee($this->employerA->name)
            ->assertDontSee($this->employerB->name)->assertSee('name="confirm"',false)->assertDontSee('data-presence');
        $this->preview('invitacion',$response);
        $this->preview('recuperar',$this->get(route('identity.recover'))->assertOk()->assertSee('Código personal'));
        $this->preview('vencida',$this->get(route('identity.invitation.show',str_repeat('0',64)))->assertStatus(410));
        [, $mailToken]=$this->invitation(channel:'email',email:'titular-ficticio@example.test');
        $this->preview('invitacion-correo',$this->get(route('identity.invitation.show',$mailToken))->assertOk()->assertSee('name="personal_email"',false));
        $this->assertSame('pending',$inv->fresh()->status);
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $response->assertHeader('Referrer-Policy','no-referrer');
    }
    public function test_own_account_branding_and_codes_render_without_other_company_data(): void
    {
        $this->identityFixtures(); $user=$this->newIdentity(username:'ana.ficticia',number:'00024');
        $program=LoyaltyProgram::create(['organization_id'=>$this->employerA->id,'name'=>'Identidad ficticia','visits_required'=>5,'primary_color'=>'#FFE168',
            'logo_path'=>'loyalty/'.$this->employerA->id.'/logo/ficticia.png']);
        $this->ownIdentity($user)->withSession(['employee_organization_id'=>$this->employerA->id]);
        $this->preview('perfil',$this->get('/mi-espacio')->assertOk()->assertSee('--identity-color:#FFE168',false)->assertSee('--identity-ink:#000000',false)->assertDontSee($this->employerB->name));
        $this->preview('cuenta',$this->get(route('identity.account'))->assertOk()->assertSee('ana.ficticia')->assertSee('Datos de contacto')->assertDontSee($this->responsible->email));
        $this->preview('codigos',$this->post(route('identity.codes'),['current_password'=>'IdentityPassword2026'])->assertOk());
        [, $token]=app(AccountRecovery::class)->challenge($user,'verify_email','personal@example.test');
        $this->preview('verificar',$this->get(route('identity.challenge.show',$token))->assertOk()->assertSee('Verificar mi correo personal'));
        Auth::logout();
        $this->get(route('identity.challenge.show',$token))->assertOk()->assertSee('vuelve a abrir este enlace')->assertDontSee('name="confirm"',false);
        $program->forceFill(['primary_color'=>'#000000'])->save();
        $this->assertSame('#FFFFFF',app(EmployeePortalBranding::class)->for($this->employerA)['ink']);
        $program->forceFill(['primary_color'=>'#ZZZZZZ'])->save();
        $this->assertSame('#7A3CFF',app(EmployeePortalBranding::class)->for($this->employerA)['color']);
        $this->assertNull(app(EmployeePortalBranding::class)->for($this->employerB)['logo']);
        $program->forceFill(['logo_path'=>'loyalty/'.$this->employerA->id.'/logo/ficticia.png'])->save();
        $this->assertStringEndsWith('/loyalty/'.$this->employerA->id.'/logo/ficticia.png',app(EmployeePortalBranding::class)->for($this->employerA)['logo']);
        $program->forceFill(['logo_path'=>'loyalty/'.$this->employerB->id.'/logo/ajena.png'])->save();
        $this->assertNull(app(EmployeePortalBranding::class)->for($this->employerA)['logo']);
    }
    public function test_management_qr_and_independent_review_views_preserve_scope(): void
    {
        $this->identityFixtures(); $user=$this->newIdentity(username:'ana.ficticia'); $this->invitation($this->employerB,'FOREIGN');
        $this->ownIdentity($this->responsible)->withSession(['organization_id'=>$this->employerA->id]);
        $this->preview('gestion',$this->get(route('admin.employee-access.invitations'))->assertOk()->assertSee('Incorporación de empleados')->assertDontSee('FOREIGN')->assertDontSee($this->employerB->name));
        $this->preview('qr',$this->post(route('admin.employee-access.invite'),['organization_id'=>$this->employerA->id,'channel'=>'qr','confirm'=>1])->assertOk()->assertSee('data:image/png;base64,',false));
        $id=EmployeeAccessIdentifier::where('user_id',$user->id)->firstOrFail();
        [$case,$challenge,$token]=app(AccountRecovery::class)->supervised($this->responsible,$this->employerA->id,$id->id);
        $this->preview('restablecer',$this->get(route('identity.challenge.show',$token))->assertOk()->assertSee('Establecer nueva contraseña'));
        $this->accessGrant($user,$this->employerB);
        [$case]=app(AccountRecovery::class)->supervised($this->responsible,$this->employerA->id,$id->id);
        $reviewer=\App\Models\User::factory()->create(['name'=>'Revisora ficticia']); config(['identity.recovery_reviewers'=>[$reviewer->id]]);
        $this->ownIdentity($reviewer);
        $this->preview('revision',$this->get(route('identity.reviews'))->assertOk()->assertSee('Pendiente de evidencia independiente')->assertDontSee('Registrar revisión'));
        $this->preview('evidencia',$this->get(route('identity.case.show',$case->id))->assertOk());
        $this->assertSame('needs_independent_evidence',AccountRecoveryCase::find($case->id)->status);
    }
    private function preview(string $name, TestResponse $response): void
    {
        if (getenv('DA01B_EXPORT_UI')!=='1') return;
        $directory=base_path('docs/asistencia/evidencias/da01b-ui');
        if (! is_dir($directory)) mkdir($directory,0777,true);
        $html=preg_replace('/(name="_token" value=")[^"]*/','$1test-only',$response->getContent());
        $html=preg_replace('~(/(?:incorporacion|identidad/confirmar)/)[a-f0-9]{64}~','$1invalid-preview-token',$html);
        $html=preg_replace('/[a-f0-9]{24}\.[a-f0-9]{32}/',str_repeat('DEMO',6).'.'.str_repeat('DEMO',8),$html);
        $invalidQr='data:image/png;base64,'.base64_encode(app(\App\Services\SmartLinkQrService::class)->png('https://example.test/invitacion-no-valida'));
        $html=preg_replace('~data:image/png;base64,[A-Za-z0-9+/=]+~',$invalidQr,$html);
        $html=str_replace(['http://localhost','https://localhost'],'',$html);
        $html=preg_replace('~/storage/loyalty/[0-9]+/logo/ficticia\.png~','/fixture-logo.png',$html);
        if (! is_file($directory.'/fixture-logo.png')) {
            $logo=imagecreatetruecolor(90,90); $bg=imagecolorallocate($logo,255,225,104); $ink=imagecolorallocate($logo,24,36,49);
            imagefill($logo,0,0,$bg); imagefilledrectangle($logo,22,18,32,72,$ink); imagefilledrectangle($logo,58,18,68,72,$ink); imagefilledrectangle($logo,22,39,68,49,$ink);
            imagepng($logo,$directory.'/fixture-logo.png'); imagedestroy($logo);
        }
        file_put_contents($directory.'/'.$name.'.html',$html);
    }
}

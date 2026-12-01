<?php

namespace Tests\Feature;

use App\Identity\AccountRecovery;
use App\Identity\EmployeeInvitations;
use App\Identity\EmployeeNumbers;
use App\Identity\PersonalIdentity;
use App\Models\EmployeeAccessGrant;
use App\Models\EmployeeAccessIdentifier;
use App\Models\EmployeeAccessInvitation;
use App\Models\IdentityChallenge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesEmployeeIdentity;
use Tests\TestCase;

class EmployeeIdentityTest extends TestCase
{
    use CreatesEmployeeIdentity, RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->identityFixtures(); }

    public function test_automatic_and_manual_numbers_preserve_zeros_and_history(): void
    {
        $numbers=app(EmployeeNumbers::class);
        $a=$numbers->reserve($this->responsible,$this->employerA->id);
        $this->assertSame('001',$a->employee_number);
        $this->assertSame('002',$numbers->reserve($this->responsible,$this->employerA->id)->employee_number);
        $this->assertSame('0007',$numbers->reserve($this->responsible,$this->employerA->id,'0007')->employee_number);
        $this->assertSame('008',$numbers->reserve($this->responsible,$this->employerA->id)->employee_number);
        $this->assertSame('001',$numbers->reserve($this->responsible,$this->employerB->id)->employee_number);
        $a->forceFill(['status'=>'disabled'])->save();
        try { $numbers->reserve($this->responsible,$this->employerA->id,'001'); $this->fail('Historical number reused.'); }
        catch (ValidationException) { $this->assertDatabaseCount('employee_access_identifiers',5); }
    }
    public function test_numbers_are_not_truncated_or_cast_to_machine_integers(): void
    {
        $numbers=app(EmployeeNumbers::class);
        $numbers->reserve($this->responsible,$this->employerA->id,'9999999999999999999999999999999');
        $this->assertSame('10000000000000000000000000000000',$numbers->reserve($this->responsible,$this->employerA->id)->employee_number);
        $this->assertSame('AB-024',$numbers->reserve($this->responsible,$this->employerB->id,'ab-024')->employee_number);
    }
    public function test_get_does_not_consume_and_post_creates_account_without_email_or_admin_role(): void
    {
        [$inv,$token]=$this->invitation();
        $count=User::count();
        $this->get(route('identity.invitation.show',$token))->assertOk()->assertDontSee($this->employee->email)->assertDontSee('data-presence');
        $this->get(route('identity.invitation.show',$token))->assertOk();
        $this->assertSame('pending',$inv->fresh()->status);
        $data=['mode'=>'new','name'=>'Nueva persona ficticia','username'=>'persona024','password'=>'IdentityPassword2026','password_confirmation'=>'IdentityPassword2026','confirm'=>'1'];
        $this->post(route('identity.invitation.accept',$token),array_replace($data,['confirm'=>'0']))->assertSessionHasErrors('confirm');
        $this->post(route('identity.invitation.accept',$token),$data)->assertRedirect(route('employee.home'));
        $user=User::where('username','persona024')->firstOrFail();
        $this->assertNull($user->email); $this->assertNull($user->email_verified_at);
        $this->assertSame($count+1,User::count());
        $this->assertDatabaseMissing('organization_user',['user_id'=>$user->id]);
        $this->assertDatabaseHas('employee_access_grants',['organization_id'=>$this->employerA->id,'user_id'=>$user->id,'status'=>'active']);
        $this->get('/mi-espacio')->assertOk()->assertSee('Nueva persona ficticia')->assertSee('Sin correo personal');
        $this->post(route('identity.invitation.accept',$token),['mode'=>'existing','current_password'=>'IdentityPassword2026','confirm'=>'1'])->assertGone();
        $this->assertSame($count+1,User::count());
    }
    public function test_email_invitation_is_bearer_activation_without_second_code(): void
    {
        [$inv,$token]=$this->invitation(channel:'email',email:'nueva@example.test');
        $user=app(EmployeeInvitations::class)->consume($token,null,['name'=>'Titular ficticio','username'=>'correo024','password'=>'IdentityPassword2026','personal_email'=>1]);
        $this->assertSame('nueva@example.test',$user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('consumed',$inv->fresh()->status);
        $this->assertDatabaseHas('account_security_events',['invitation_id'=>$inv->id,'action'=>'invitation_accepted','actor_user_id'=>$user->id]);
    }
    public function test_existing_account_authenticates_and_accepts_without_password_or_email_changes(): void
    {
        [, $token]=$this->invitation(channel:'email',email:'direccion-distinta@example.test');
        $before=User::count(); $hash=$this->dual->password; $email=$this->dual->email;
        $this->post(route('identity.invitation.login',$token))->assertRedirect(route('login'));
        $this->post('/login',['email'=>$email,'password'=>'password'])->assertRedirect(route('identity.invitation.resume'));
        $this->get('/incorporacion/continuar')->assertRedirect(route('identity.invitation.show',$token));
        $this->post(route('identity.invitation.accept',$token),['mode'=>'existing','current_password'=>'password','confirm'=>'1'])->assertRedirect();
        $this->assertSame($before,User::count());
        $this->assertSame($hash,$this->dual->fresh()->password); $this->assertSame($email,$this->dual->fresh()->email);
        $this->assertDatabaseHas('organization_user',['organization_id'=>$this->employerA->id,'user_id'=>$this->dual->id,'role'=>'organization_admin']);
    }
    public function test_invitation_cannot_link_an_existing_email_or_replace_a_bound_identity(): void
    {
        [, $token]=$this->invitation(channel:'email',email:$this->dual->email);
        try { app(EmployeeInvitations::class)->consume($token,null,['name'=>'Otra persona','username'=>'otra024','password'=>'IdentityPassword2026']); $this->fail(); }
        catch (ValidationException) { $this->assertDatabaseMissing('users',['username'=>'otra024']); }
        $user=$this->newIdentity(username:'titular');
        $id=EmployeeAccessIdentifier::where('user_id',$user->id)->firstOrFail();
        [$inv,$replacement]=app(EmployeeInvitations::class)->issue($this->responsible,$this->employerA->id,$id->id,'qr',null);
        try { app(EmployeeInvitations::class)->consume($replacement,$this->dual,['current_password'=>'password']); $this->fail(); }
        catch (ValidationException) { $this->assertSame($user->id,$id->fresh()->user_id); $this->assertSame('pending',$inv->fresh()->status); }
    }
    public function test_rehire_keeps_user_and_number_and_requires_new_holder_acceptance(): void
    {
        $user=$this->newIdentity(username:'recontrato',number:'00024');
        $grant=EmployeeAccessGrant::where('user_id',$user->id)->firstOrFail();
        app(\App\Attendance\EmployeeAccess::class)->change($this->responsible,$this->employerA->id,$grant->id,$grant->revision,'withdrawn');
        $id=EmployeeAccessIdentifier::where('user_id',$user->id)->firstOrFail();
        [, $token]=app(EmployeeInvitations::class)->issue($this->responsible,$this->employerA->id,$id->id,'qr',null);
        $this->assertSame('withdrawn',$grant->fresh()->status);
        $result=app(EmployeeInvitations::class)->consume($token,$user,['current_password'=>'IdentityPassword2026']);
        $this->assertSame($user->id,$result->id); $this->assertSame('00024',$id->fresh()->employee_number);
        $this->assertSame('active',$grant->fresh()->status);
        $this->assertSame($grant->fresh()->revision,$grant->fresh()->accepted_revision);
    }
    public function test_three_login_modes_and_tenant_number_resolution(): void
    {
        $a=$this->newIdentity(username:'acceso_a',number:'024');
        $b=$this->newIdentity($this->employerB,'acceso_b','024');
        $a->forceFill(['email'=>'personal@example.test','email_verified_at'=>now()])->save();
        foreach ([['mode'=>'username','username'=>' ACCESO_A '],['mode'=>'personal_email','email'=>'PERSONAL@EXAMPLE.TEST'],['mode'=>'employee_number','company_code'=>'hrz','employee_number'=>'024']] as $login) {
            Auth::logout(); $this->app['session']->flush();
            $this->post('/login',$login+['password'=>'IdentityPassword2026'])->assertRedirect(route('employee.home'));
            $this->assertAuthenticatedAs($a);
        }
        Auth::logout(); $this->app['session']->flush();
        $this->post('/login',['mode'=>'employee_number','company_code'=>'VLL','employee_number'=>'024','password'=>'IdentityPassword2026'])->assertRedirect();
        $this->assertAuthenticatedAs($b); $this->assertSame($this->employerB->id,session('employee_organization_id'));
        Auth::logout(); $this->app['session']->flush();
        $this->post('/login',['mode'=>'employee_number','company_code'=>'HRZ','employee_number'=>'24','password'=>'IdentityPassword2026'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
    public function test_unverified_personal_email_cannot_use_legacy_login_or_reset_bypass(): void
    {
        $user=$this->newIdentity(username:'sinverificar');
        $user->forceFill(['email'=>'not-verified@example.test'])->save();
        foreach (['legacy','personal_email'] as $mode) $this->post('/login',['mode'=>$mode,'email'=>$user->email,'password'=>'IdentityPassword2026'])->assertSessionHasErrors('email');
        $token=Password::createToken($user);
        $this->post('/reset-password',['token'=>$token,'email'=>$user->email,'password'=>'RecoveredPassword2026','password_confirmation'=>'RecoveredPassword2026'])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('IdentityPassword2026',$user->fresh()->password));
        $this->post('/recuperar-acceso/correo',['email'=>$user->email])->assertSessionHas('status');
        $this->assertDatabaseCount('identity_challenges',0);
    }
    public function test_global_username_survives_labor_revocation_and_no_admin_landing_is_invented(): void
    {
        $user=$this->newIdentity(username:'historia');
        $grant=EmployeeAccessGrant::where('user_id',$user->id)->firstOrFail();
        app(\App\Attendance\EmployeeAccess::class)->change($this->responsible,$this->employerA->id,$grant->id,$grant->revision,'security_revoked');
        $this->post('/login',['mode'=>'employee_number','company_code'=>'HRZ','employee_number'=>'001','password'=>'IdentityPassword2026'])->assertSessionHasErrors();
        $this->post('/login',['mode'=>'username','username'=>'historia','password'=>'IdentityPassword2026'])->assertRedirect(route('identity.account'));
        $this->get(route('identity.account'))->assertOk();
        $this->get('/admin/account')->assertForbidden();
    }
    public function test_reissue_correction_and_revocation_are_audited_and_old_jobs_do_not_send(): void
    {
        [$first,$oldToken,$id]=$this->invitation(channel:'email',email:'error@example.test');
        $oldJob=$this->latestMailJob();
        [$second,$newToken]=app(EmployeeInvitations::class)->issue($this->responsible,$this->employerA->id,$id->id,'email','correcto@example.test');
        $oldJob->handle(); Mail::assertNothingSent();
        $this->assertNull(app(EmployeeInvitations::class)->inspect($oldToken));
        $this->latestMailJob()->handle(); Mail::assertSent(\App\Mail\IdentityMail::class,1);
        $this->assertSame('provider_accepted',$second->fresh()->delivery_status); $this->assertNull($second->fresh()->used_at);
        $this->assertStringNotContainsString('correcto@example.test',DB::table('employee_access_invitations')->where('id',$second->id)->value('recipient'));
        $this->assertNotSame($newToken,$second->token_hash);
        $this->assertDatabaseHas('account_security_events',['invitation_id'=>$first->id,'action'=>'invitation_replaced','actor_user_id'=>$this->responsible->id]);
        app(EmployeeInvitations::class)->revoke($this->responsible,$this->employerA->id,$second->id,$second->revision);
        $this->get(route('identity.invitation.show',$newToken))->assertGone();
    }
    public function test_delivery_failure_expiration_and_revoked_issuer_fail_closed(): void
    {
        [$inv,$token]=$this->invitation(channel:'email',email:'ficticio@example.test');
        config(['notifications.email_enabled'=>false]); $this->latestMailJob()->handle();
        $this->assertSame('failed',$inv->fresh()->delivery_status); Mail::assertNothingSent();
        $this->travel(25)->hours(); $this->assertNull(app(EmployeeInvitations::class)->inspect($token)); $this->travelBack();
        DB::table('employee_access_managers')->where('organization_id',$this->employerA->id)->update(['revoked_at'=>now()]);
        $this->assertNull(app(EmployeeInvitations::class)->inspect($token));
        $this->assertSame('pending',$inv->fresh()->status);
    }
    public function test_tenant_scope_extra_fields_and_unauthorized_management(): void
    {
        [$inv,,$id]=$this->invitation($this->employerB);
        $this->ownIdentity($this->dual)->withSession(['organization_id'=>$this->employerA->id])->get(route('admin.employee-access.invitations'))->assertForbidden();
        $this->ownIdentity($this->responsible)->withSession(['organization_id'=>$this->employerA->id]);
        $data=['organization_id'=>$this->employerA->id,'identifier_id'=>$id->id,'channel'=>'qr','confirm'=>'1'];
        $this->post(route('admin.employee-access.invite'),$data)->assertNotFound();
        $this->post(route('admin.employee-access.invitation-revoke',$inv->id),['organization_id'=>$this->employerA->id,'revision'=>$inv->revision,'confirm'=>'1'])->assertNotFound();
        $this->post(route('admin.employee-access.invite'),array_replace($data,['identifier_id'=>null,'user_id'=>$this->employee->id]))->assertSessionHasErrors('user_id');
        $this->assertDatabaseCount('employee_access_identifiers',1);
    }
    public function test_contact_edit_and_email_confirmation_keep_old_email_until_verified(): void
    {
        $user=$this->newIdentity(username:'contacto');
        $this->ownIdentity($user);
        $this->put(route('identity.contact.update'),['current_password'=>'IdentityPassword2026','phone'=>'5550000000','role_email'=>'puesto@example.test'])->assertRedirect();
        $this->assertDatabaseCount('user_contact_points',2);
        $this->assertNull($user->fresh()->email);
        $this->post(route('identity.email.request'),['current_password'=>'IdentityPassword2026','email'=>'personal-contacto@example.test','personal'=>'1'])->assertRedirect();
        $token=$this->mailToken($this->latestMailJob());
        $this->assertNull($user->fresh()->email);
        $this->get(route('identity.challenge.show',$token))->assertOk();
        $this->assertNull($user->fresh()->email);
        $this->post(route('identity.challenge.consume',$token),['purpose'=>'verify_email','confirm'=>'1'])->assertRedirect(route('identity.account'));
        $this->assertSame('personal-contacto@example.test',$user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get(route('identity.account'))->assertOk()->assertSee('Correo verificado');
        $this->post(route('identity.challenge.consume',$token),['purpose'=>'verify_email','confirm'=>'1'])->assertGone();
    }
    public function test_contact_and_verification_cannot_change_another_account(): void
    {
        $user=$this->newIdentity(username:'propia');
        app(PersonalIdentity::class)->requestEmail($user,'IdentityPassword2026','propia@example.test');
        $token=$this->mailToken($this->latestMailJob());
        $this->ownIdentity($this->dual);
        $this->post(route('identity.challenge.consume',$token),['purpose'=>'verify_email','confirm'=>'1'])->assertGone();
        $this->put(route('identity.contact.update'),['current_password'=>'password','user_id'=>$user->id,'phone'=>'555'])->assertSessionHasErrors('user_id');
        $this->assertNull($user->fresh()->email);
        $this->assertDatabaseCount('user_contact_points',0);
    }
    public function test_personal_recovery_codes_are_private_single_use_and_revoke_old_sessions(): void
    {
        $user=$this->newIdentity(username:'codigos');
        $service=app(AccountRecovery::class); $codes=$service->codes($user,'IdentityPassword2026');
        $this->assertCount(10,$codes);
        $raw=DB::table('account_recovery_codes')->get()->toJson();
        foreach ($codes as $code) $this->assertStringNotContainsString(explode('.',$code)[1],$raw);
        $this->ownIdentity($user)->get(route('identity.account'))->assertOk();
        $service->resetCode('codigos',$codes[0],'RecoveredPassword2026');
        $this->get(route('identity.account'))->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('RecoveredPassword2026',$user->fresh()->password));
        foreach ([$codes[0],$codes[1]] as $code) {
            try { $service->resetCode('codigos',$code,'StolenPassword2026'); $this->fail(); }
            catch (ValidationException) { $this->addToAssertionCount(1); }
        }
        $this->assertSame('active',EmployeeAccessGrant::where('user_id',$user->id)->value('status'));
    }
    public function test_codes_regeneration_and_password_change_without_email(): void
    {
        $user=$this->newIdentity(username:'sincorreo'); $service=app(AccountRecovery::class);
        $old=$service->codes($user,'IdentityPassword2026'); $new=$service->codes($user,'IdentityPassword2026');
        $this->assertSame(10,DB::table('account_recovery_codes')->whereNotNull('revoked_at')->count());
        $this->ownIdentity($user)->withSession(['employee_organization_id'=>$this->employerA->id])->put('/mi-espacio/cuenta/password',[
            'organization_id'=>$this->employerA->id,'current_password'=>'IdentityPassword2026','password'=>'ChangedPassword2026','password_confirmation'=>'ChangedPassword2026'])->assertRedirect();
        $this->get(route('identity.account'))->assertOk();
        $this->assertSame(2,$user->fresh()->credential_version);
        $this->assertSame(20,DB::table('account_recovery_codes')->whereNotNull('revoked_at')->count());
    }
    public function test_verified_personal_email_reset_rotates_credentials_and_cannot_be_replayed(): void
    {
        $user=$this->newIdentity(username:'recuperable'); $user->forceFill(['email'=>'recuperable@example.test','email_verified_at'=>now()])->save();
        $before=$user->remember_token;
        $this->post('/recuperar-acceso/correo',['email'=>$user->email])->assertSessionHas('status');
        $token=$this->mailToken($this->latestMailJob());
        $this->get(route('identity.challenge.show',$token))->assertOk();
        $this->assertTrue(Hash::check('IdentityPassword2026',$user->fresh()->password));
        $data=['purpose'=>'recovery','password'=>'RecoveredPassword2026','password_confirmation'=>'RecoveredPassword2026','confirm'=>'1'];
        $this->post(route('identity.challenge.consume',$token),$data)->assertRedirect(route('login'));
        $this->assertGuest(); $this->assertNotSame($before,$user->fresh()->remember_token);
        $this->post(route('identity.challenge.consume',$token),$data)->assertGone();
    }
    public function test_supervised_recovery_rechecks_multi_company_and_administrative_access(): void
    {
        $user=$this->newIdentity(username:'supervisada'); $service=app(AccountRecovery::class);
        $id=EmployeeAccessIdentifier::where('user_id',$user->id)->firstOrFail();
        [$case,$challenge,$token]=$service->supervised($this->responsible,$this->employerA->id,$id->id);
        $this->assertNotNull($token);
        $this->accessGrant($user,$this->employerB,'historical');
        try { $service->reset($token,'StolenPassword2026'); $this->fail(); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        [$independent,$none,$raw]=$service->supervised($this->responsible,$this->employerA->id,$id->id);
        $this->assertNull($raw); $this->assertSame('needs_independent_evidence',$independent->status);
        $this->assertTrue(Hash::check('IdentityPassword2026',$user->fresh()->password));
    }
    public function test_independent_recovery_requires_bound_factor_and_two_unrelated_reviewers(): void
    {
        $user=$this->newIdentity(username:'independiente'); $this->accessGrant($user,$this->employerB);
        $service=app(AccountRecovery::class); $codes=$service->codes($user,'IdentityPassword2026');
        $id=EmployeeAccessIdentifier::where('user_id',$user->id)->firstOrFail();
        [$case]=$service->supervised($this->responsible,$this->employerA->id,$id->id);
        $r1=User::factory()->create(['email'=>'review1@example.test']); $r2=User::factory()->create(['email'=>'review2@example.test']);
        config(['identity.recovery_reviewers'=>[$r1->id,$r2->id,$this->responsible->id]]);
        try { $service->review($r1,$case->id,1,'password'); $this->fail(); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(409,$e->getStatusCode()); }
        $service->proveCase($case->id,$codes[0]);
        try { $service->review($this->responsible,$case->id,2,'password'); $this->fail(); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        [$first,,$nothing]=$service->review($r1,$case->id,2,'password'); $this->assertNull($nothing);
        try { $service->review($r1,$case->id,$first->revision,'password'); $this->fail(); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        [,,$token]=$service->review($r2,$case->id,$first->revision,'password');
        $service->reset($token,'RecoveredPassword2026');
        $this->assertTrue(Hash::check('RecoveredPassword2026',$user->fresh()->password));
        $this->assertSame(2,EmployeeAccessGrant::where('user_id',$user->id)->where('status','active')->count());
    }
    public function test_company_superadmin_and_commercial_do_not_become_identity_reviewers(): void
    {
        foreach ([$this->responsible, User::factory()->superAdmin()->create(), User::factory()->create(['internal_role'=>'commercial_executive'])] as $actor) {
            $this->ownIdentity($actor)->get(route('identity.reviews'))->assertForbidden();
        }
    }
    public function test_database_rejects_identifier_cross_tenant_invitation_and_duplicate_email(): void
    {
        [$inv,,$id]=$this->invitation();
        $ops=[fn()=>DB::table('employee_access_identifiers')->where('id',$id->id)->update(['employee_number'=>'bad number']),
            fn()=>DB::table('employee_access_invitations')->where('id',$inv->id)->update(['organization_id'=>$this->employerB->id]),
            fn()=>DB::table('users')->where('id',$this->employee->id)->update(['email'=>strtoupper($this->dual->email)]),
            fn()=>DB::table('users')->where('id',$this->employee->id)->update(['username'=>'Bad User']),
            fn()=>DB::table('users')->where('id',$this->employee->id)->update(['credential_version'=>0])];
        foreach ($ops as $op) { try { DB::transaction($op); $this->fail('Invariant bypassed.'); } catch (\Illuminate\Database\QueryException) { $this->addToAssertionCount(1); } }
    }
    public function test_ambiguous_legacy_emails_are_not_selected_or_migrated_automatically(): void
    {
        DB::statement('DROP INDEX users_email_canonical_unique');
        $a=User::factory()->create(['email'=>'case@example.test']); $b=User::factory()->create(['email'=>'CASE@example.test']);
        $this->post('/login',['email'=>'case@example.test','password'=>'password'])->assertSessionHasErrors('email'); $this->assertGuest();
        $migration=require database_path('migrations/2026_11_28_000002_extend_account_identity.php');
        try { $migration->up(); $this->fail('Ambiguous migration accepted.'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('ambiguous legacy emails',$e->getMessage()); }
        $this->assertSame('case@example.test',$a->fresh()->email); $this->assertSame('CASE@example.test',$b->fresh()->email);
    }
    public function test_csrf_and_disabled_identity_routes_do_not_mutate_accounts(): void
    {
        [, $token]=$this->invitation();
        $middleware=new class($this->app,$this->app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken { protected function runningUnitTests() { return false; } };
        $this->app->instance(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,$middleware);
        $this->post(route('identity.invitation.accept',$token),[])->assertStatus(419);
        $this->post(route('identity.recover.code'),[])->assertStatus(419);
        config(['identity.enabled'=>false]);
        $this->get(route('identity.invitation.show',$token))->assertNotFound();
        $this->assertSame(3,User::count());
    }
    public function test_username_validation_and_alias_rate_limit_cannot_be_bypassed(): void
    {
        foreach (['admin','Root','a b','ácceso','ab',str_repeat('a',33)] as $name) {
            try { \App\Identity\IdentitySupport::username($name); $this->fail('Invalid username accepted.'); }
            catch (ValidationException) { $this->addToAssertionCount(1); }
        }
        $user=$this->newIdentity(username:'limite'); $user->forceFill(['email'=>'limite@example.test','email_verified_at'=>now()])->save();
        for ($i=0;$i<5;$i++) $this->post('/login',['mode'=>'username','username'=>'limite','password'=>'wrong'])->assertSessionHasErrors();
        $this->post('/login',['email'=>$user->email,'password'=>'IdentityPassword2026'])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_recovery_revocation_is_scoped_and_invalidates_the_issued_qr(): void
    {
        $user=$this->newIdentity(); $id=EmployeeAccessIdentifier::where('user_id',$user->id)->firstOrFail();
        [$case,$challenge,$token]=app(AccountRecovery::class)->supervised($this->responsible,$this->employerA->id,$id->id);
        $this->ownIdentity($this->responsible)->withSession(['organization_id'=>$this->employerB->id]);
        $this->post(route('admin.employee-access.recovery-revoke',$case->id),['organization_id'=>$this->employerB->id,'revision'=>1,'confirm'=>1])->assertNotFound();
        $this->assertSame('approved',$case->fresh()->status);
        $this->withSession(['organization_id'=>$this->employerA->id]);
        $this->post(route('admin.employee-access.recovery-revoke',$case->id),['organization_id'=>$this->employerA->id,'revision'=>1,'confirm'=>1])->assertRedirect();
        $this->assertSame('revoked',$case->fresh()->status); $this->assertNotNull($challenge->fresh()->revoked_at);
        $this->assertNull(app(AccountRecovery::class)->inspect($token));
        $this->assertSame(1,$user->fresh()->credential_version);
        $this->assertDatabaseHas('account_security_events',['action'=>'recovery_case_revoked','case_id'=>$case->id]);
    }

    public function test_legacy_session_without_version_rejects_changed_password_hash(): void
    {
        $this->actingAs($this->employee)->withSession(['password_hash_web'=>Hash::make('obsolete')]);
        $this->get('/')->assertRedirect(route('login')); $this->assertGuest();
    }

    public function test_delivery_email_does_not_become_a_personal_factor_without_holder_choice(): void
    {
        [, $token]=$this->invitation(channel:'email',email:'puesto@example.test');
        $this->get(route('identity.invitation.show',$token))->assertOk()->assertSee('es personal y no corresponde a un puesto compartido');
        $this->post(route('identity.invitation.accept',$token),['mode'=>'new','confirm'=>1,'name'=>'Titular ficticio','username'=>'solo.canal',
            'password'=>'IdentityPassword2026','password_confirmation'=>'IdentityPassword2026'])->assertRedirect();
        $user=User::where('username','solo.canal')->firstOrFail();
        $this->assertNull($user->email); $this->assertNull($user->email_verified_at);
        $this->assertDatabaseHas('employee_access_grants',['user_id'=>$user->id,'status'=>'active']);
    }

    public function test_legacy_account_must_choose_username_before_generating_usable_codes(): void
    {
        $this->ownIdentity($this->employee)->post(route('identity.codes'),['current_password'=>'password'])->assertSessionHasErrors('username');
        $this->assertDatabaseCount('account_recovery_codes',0);
    }
}

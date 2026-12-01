<?php

namespace Tests\Feature;

use App\Attendance\{LaborDomain,LaborPolicy};
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\CreatesLaborDomain;
use Tests\TestCase;

class LaborDomainTest extends TestCase
{
    use RefreshDatabase, CreatesLaborDomain;
    protected function setUp(): void { parent::setUp(); $this->laborFixtures(); }
    private function denied(callable $f,int $status=409): void
    {
        try {$f();$this->fail('Expected rejection.');} catch(HttpException $e){$this->assertSame($status,$e->getStatusCode());}
    }
    private function invalid(callable $f,string $key): void
    {
        try {$f();$this->fail('Expected validation.');} catch(ValidationException $e){$this->assertArrayHasKey($key,$e->errors());}
    }
    public function test_t502_01_independent_employee_and_atomic_optional_period(): void
    {
        $users=DB::table('users')->count();$grants=DB::table('employee_access_grants')->count(); $e=$this->person();
        $this->assertSame($users,DB::table('users')->count());$this->assertSame($grants,DB::table('employee_access_grants')->count());
        $this->assertNull(DB::table('employee_access_identifiers')->find($e->identifier_id)->user_id);$this->assertDatabaseCount('employments',0);
        $p=$this->patron();
        $this->invalid(fn()=>$this->cmd('employee.create',['display_name'=>'Falla atómica','number_mode'=>'automatic','employer_entity_id'=>$p->id,'starts_on'=>'2019-01-01','calendar_timezone'=>'UTC']),'starts_on');
        $this->assertDatabaseCount('employees',1);$this->assertDatabaseCount('employee_access_identifiers',1);
    }
    public function test_t502_02_reserved_numbers_are_not_backfilled_recycled_or_renumbered(): void
    {
        $n=app(\App\Identity\EmployeeNumbers::class)->reserve($this->responsible,$this->employerA->id,'024');
        $this->assertDatabaseCount('employees',0);$e=$this->person($n->id);$this->denied(fn()=>$this->person($n->id));
        $this->cmd('employee.create',['display_name'=>'Otra ficticia','number_mode'=>'manual','employee_number'=>'24']);
        $b=$this->cmd('employee.create',['display_name'=>'Beta ficticia','number_mode'=>'manual','employee_number'=>'024'],org:$this->employerB->id);
        $this->assertDatabaseCount('employees',3);$this->assertSame('024',$n->fresh()->employee_number);
        DB::table('employee_access_identifiers')->where('id',$n->id)->update(['status'=>'disabled']);
        $this->denied(fn()=>$this->person($n->id));$this->assertSame($n->id,DB::table('employees')->find($e->id)->identifier_id);
    }
    public function test_t502_03_later_link_requires_holder_password_and_never_exposes_pending_history(): void
    {
        [$e,$u,$link]=$this->linkPerson();$p=$this->patron('Nombre privado de empleador');$this->periodFor($e,$p);
        $this->ownIdentity($u)->withSession(['employee_organization_id'=>$e->organization_id]);
        $this->get('/mi-espacio/expediente')->assertOk()->assertDontSee($e->display_name)->assertDontSee('Nombre privado de empleador');
        $this->invalid(fn()=>$this->cmd('own.accept',['revision'=>1,'current_password'=>'bad'],$link->id,actor:$u),'current_password');
        $this->cmd('own.accept',['revision'=>1,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u);
        $this->get('/mi-espacio/expediente')->assertOk()->assertSee($e->display_name)->assertSee('Nombre privado de empleador');
        $this->denied(fn()=>$this->cmd('own.accept',['revision'=>1,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u));
    }
    public function test_t502_04_07_multi_company_account_termination_preserves_other_access_and_roles(): void
    {
        [$e,$u,$link]=$this->linkPerson();$u->organizations()->attach($this->employerB,['role'=>'organization_viewer','is_active'=>true]);
        [, $token,$numberB]=$this->invitation($this->employerB,'024');
        app(\App\Identity\EmployeeInvitations::class)->consume($token,$u,['current_password'=>'IdentityPassword2026']);
        $employeeB=$this->person($numberB->id,$this->employerB->id);
        $grantB=DB::table('employee_access_grants')->where('organization_id',$this->employerB->id)->where('user_id',$u->id)->first();
        $proposal=$this->cmd('account.propose',['revision'=>1,'identifier_revision'=>$numberB->fresh()->revision,'grant_revision'=>$grantB->revision,'verification_method'=>'in_person'],$employeeB->id,$this->employerB->id);
        $this->cmd('own.accept',['revision'=>1,'current_password'=>'IdentityPassword2026'],$proposal[0]['subject'],$this->employerB->id,$u);
        $this->periodFor($employeeB,$this->patron('Patronal exclusiva Beta',$this->employerB->id));
        $this->cmd('own.accept',['revision'=>1,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u);
        $p=$this->periodFor($e,$this->patron());$password=$u->password;
        $this->cmd('employment.end',['revision'=>1,'ends_on'=>'2025-12-31','end_reason_code'=>'period_end'],$p->id);
        $this->assertSame($password,$u->fresh()->password);$this->assertTrue($u->fresh()->is_active);
        $this->assertSame(2,DB::table('employee_access_grants')->where('user_id',$u->id)->where('status','active')->count());
        $this->assertDatabaseHas('organization_user',['organization_id'=>$this->employerB->id,'user_id'=>$u->id,'role'=>'organization_viewer']);
        $this->ownIdentity($u)->withSession(['employee_organization_id'=>$e->organization_id])->get('/mi-espacio/expediente')->assertOk()->assertSee('Finalizada')->assertDontSee('Patronal exclusiva Beta');
        $this->withSession(['employee_organization_id'=>$this->employerB->id])->get('/mi-espacio/expediente')->assertOk()->assertSee('Patronal exclusiva Beta')->assertDontSee('Patronal Alfa Uno');
        $this->cmd('own.revoke',['revision'=>2,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u);
        $this->get('/mi-espacio/expediente')->assertOk()->assertSee('Patronal exclusiva Beta');
        $this->assertSame(2,DB::table('employees')->count());
    }
    public function test_t502_05_wrong_recipient_invitation_cannot_reassign_or_reveal_employee(): void
    {
        [, $token,$id]=$this->invitation(number:'ERR-001');$e=$this->person($id->id);
        $wrong=app(\App\Identity\EmployeeInvitations::class)->consume($token,null,['name'=>'Destinatario ficticio incorrecto','username'=>'wrong.person','password'=>'IdentityPassword2026']);
        $this->ownIdentity($wrong)->withSession(['employee_organization_id'=>$e->organization_id])->get('/mi-espacio/expediente')->assertOk()->assertDontSee($e->display_name);
        $this->invalid(fn()=>$this->cmd('account.propose',['revision'=>1,'identifier_revision'=>2,'grant_revision'=>1,'verification_method'=>'in_person','user_id'=>$this->employee->id],$e->id),'user_id');
        $this->assertSame($wrong->id,$id->fresh()->user_id);$this->assertDatabaseCount('employee_account_links',0);
        $this->assertSame($id->id,DB::table('employees')->find($e->id)->identifier_id);
    }
    public function test_t502_06_rehire_preserves_employee_and_number_with_new_period(): void
    {
        $e=$this->person();$p=$this->periodFor($e,$this->patron());
        $this->cmd('employment.end',['revision'=>1,'ends_on'=>'2025-02-01','end_reason_code'=>'period_end'],$p->id);
        $this->denied(fn()=>$this->cmd('employment.rehire',['revision'=>2,'starts_on'=>'2025-02-01'],$p->id));
        $this->cmd('employment.rehire',['revision'=>2,'starts_on'=>'2025-02-02'],$p->id);
        $this->assertDatabaseCount('employees',1);$this->assertDatabaseCount('employee_access_identifiers',1);$this->assertDatabaseCount('employments',2);
        $this->assertDatabaseHas('employments',['predecessor_id'=>$p->id,'employee_id'=>$e->id,'entry_kind'=>'rehire']);
    }
    public function test_t502_08_two_employers_concurrency_and_atomic_transfer(): void
    {
        $e=$this->person();$a=$this->patron();$b=$this->patron('Patronal Alfa Dos');$p=$this->periodFor($e,$a);
        $this->invalid(fn()=>$this->periodFor($e,$b),'concurrency_reason');
        $second=$this->periodFor($e,$b,concurrency:'Dos actividades simultáneas autorizadas');
        $this->assertNotSame($p->id,$second->id);
        $this->invalid(fn()=>$this->cmd('employment.transfer',['revision'=>1,'employer_entity_id'=>$b->id,'ends_on'=>'2025-03-01','starts_on'=>'2025-03-02'],$p->id),'starts_on');
        $this->assertNull(DB::table('employments')->find($p->id)->ends_on);
        $other=$this->person();$base=$this->periodFor($other,$a);
        $this->cmd('employment.transfer',['revision'=>1,'employer_entity_id'=>$b->id,'ends_on'=>'2025-03-01','starts_on'=>'2025-03-02'],$base->id);
        $this->assertDatabaseHas('employments',['predecessor_id'=>$base->id,'entry_kind'=>'employer_transfer','employer_entity_id'=>$b->id]);
    }
    public function test_t502_09_14_database_rejects_cross_tenant_references_and_invalid_states(): void
    {
        $e=$this->person();$p=$this->periodFor($e,$this->patron());$foreign=$this->patron('Beta', $this->employerB->id);
        foreach([['employments',['employer_entity_id'=>$foreign->id]],['employments',['ends_on'=>'1900-01-01']],['employees',['status'=>'invalid']]] as [$table,$changes]) {
            try {DB::transaction(fn()=>DB::table($table)->where('id',$table==='employees'?$e->id:$p->id)->update($changes));$this->fail('Constraint accepted invalid data');}
            catch(\Illuminate\Database\QueryException $error){$this->assertNotEmpty($error->errorInfo);}
        }
        $this->denied(fn()=>$this->cmd('employee.edit',['revision'=>1,'display_name'=>'Foreign','status'=>'open'],$e->id,$this->employerB->id),404);
    }
    public function test_t502_10_every_capability_is_explicit_and_internal_roles_have_no_bypass(): void
    {
        $policy=app(LaborPolicy::class);
        foreach(LaborPolicy::CAPABILITIES as $cap) {
            $this->assertTrue($policy->allows($this->responsible,$this->employerA,$cap));
            $this->assertFalse($policy->allows($this->dual,$this->employerA,$cap));
            DB::table('labor_management_permissions')->where('organization_id',$this->employerA->id)->where('capability',$cap)->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);
            $this->assertFalse($policy->allows($this->responsible,$this->employerA,$cap));
        }
        $super=User::factory()->superAdmin()->create();$this->assertFalse($policy->enter($super,$this->employerA));
        $this->actingAs($this->dual)->withSession(['organization_id'=>$this->employerA->id])->get('/admin/labor')->assertForbidden();
        config(['attendance.labor_enabled'=>false]);$this->get('/admin/labor')->assertNotFound();
    }
    public function test_t502_11_authority_revocation_blocks_pending_acceptance_and_epoch_does_not_resurrect(): void
    {
        [$e,$u,$link]=$this->linkPerson();
        DB::table('employee_access_managers')->where('organization_id',$e->organization_id)->update(['revoked_at'=>now()]);
        $this->denied(fn()=>$this->cmd('own.accept',['revision'=>1,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u),403);
        DB::table('employee_access_managers')->where('organization_id',$e->organization_id)->update(['revoked_at'=>null,'authorized_at'=>now()->addMinute()]);
        $this->assertFalse(app(LaborPolicy::class)->allows($this->responsible,$this->employerA,'account.link'));
    }
    public function test_t502_13_identity_versions_do_not_rewrite_historical_employer(): void
    {
        $employer=$this->patron('Patronal original');$e=$this->person();$p=$this->periodFor($e,$employer);
        $this->cmd('employer.identity',['revision'=>1,'legal_name'=>'Patronal renombrada','effective_on'=>'2025-01-01','change_kind'=>'correction'],$employer->id);
        $this->assertSame('Patronal original',DB::table('employer_identity_versions')->find($p->hire_identity_version_id)->legal_name);
        $this->assertDatabaseCount('employer_identity_versions',2);$this->assertSame(2,DB::table('employer_entities')->find($employer->id)->revision);
    }
    public function test_t502_15_replay_is_idempotent_payload_actor_and_revision_are_checked(): void
    {
        $command=(string)Str::uuid();$d=['command_id'=>$command,'display_name'=>'Idempotente','number_mode'=>'automatic'];
        $one=$this->cmd('employee.create',$d);$two=$this->cmd('employee.create',$d);$this->assertSame($one,$two);$this->assertDatabaseCount('employees',1);
        $this->denied(fn()=>$this->cmd('employee.create',array_replace($d,['display_name'=>'Changed'])));
        $id=$one[0]['subject'];$this->cmd('employee.edit',['revision'=>1,'display_name'=>'Corregido','status'=>'open'],$id);
        $this->denied(fn()=>$this->cmd('employee.edit',['revision'=>1,'display_name'=>'Obsoleto','status'=>'open'],$id));
    }
    public function test_t502_16_grant_and_link_revocation_are_independent(): void
    {
        [$e,$u,$link]=$this->linkPerson();$this->cmd('own.accept',['revision'=>1,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u);
        $grant=\App\Models\EmployeeAccessGrant::where('organization_id',$e->organization_id)->where('user_id',$u->id)->first();
        app(\App\Attendance\EmployeeAccess::class)->change($this->responsible,$e->organization_id,$grant->id,$grant->revision,'historical');
        $this->ownIdentity($u)->withSession(['employee_organization_id'=>$e->organization_id])->get('/mi-espacio/expediente')->assertOk()->assertSee($e->display_name);
        $this->cmd('own.revoke',['revision'=>2,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u);
        $this->get('/mi-espacio/expediente')->assertOk()->assertDontSee($e->display_name);$this->assertSame('historical',$grant->fresh()->status);
    }
    public function test_t502_16_expiry_rejection_and_fresh_account_controls(): void
    {
        [$e,$u,$link]=$this->linkPerson();
        $this->travel(8)->days();
        $this->denied(fn()=>$this->cmd('own.accept',['revision'=>1,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u));
        $this->travelBack();
        $this->cmd('own.reject',['revision'=>1,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u);
        $this->assertDatabaseHas('employee_account_links',['id'=>$link->id,'status'=>'rejected']);
        $this->denied(fn()=>$this->cmd('own.accept',['revision'=>2,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u));
        $policy=app(LaborPolicy::class);
        foreach(['withdrawn','security_revoked'] as $status){
            DB::table('employee_access_grants')->where('organization_id',$e->organization_id)->where('user_id',$u->id)->update(['status'=>$status]);
            $this->denied(fn()=>$policy->ownGrant($u,$e->organization_id),403);
        }
        DB::table('employee_access_grants')->where('organization_id',$e->organization_id)->where('user_id',$u->id)->update(['status'=>'active']);
        $u->forceFill(['is_active'=>false])->save();$this->denied(fn()=>$policy->ownGrant($u,$e->organization_id),403);
        $u->forceFill(['is_active'=>true])->save();$this->employerA->forceFill(['is_active'=>false])->save();
        $this->denied(fn()=>$policy->ownGrant($u,$e->organization_id),403);
    }
    public function test_t502_09_composite_references_reject_foreign_identity_and_audit_targets(): void
    {
        [$e,$u,$link]=$this->linkPerson();$patron=$this->patron();$period=$this->periodFor($e,$patron);
        $foreign=$this->person(org:$this->employerB->id);$foreignPatron=$this->patron('Otra patronal',$this->employerB->id);$foreignPeriod=$this->periodFor($foreign,$foreignPatron);
        $event=DB::table('labor_domain_events')->where('employee_id',$e->id)->first();
        foreach([
            ['employees',$e->id,['identifier_id'=>$foreign->identifier_id]],
            ['employments',$period->id,['employee_id'=>$foreign->id]],
            ['employments',$period->id,['hire_identity_version_id'=>$foreignPeriod->hire_identity_version_id]],
            ['employments',$period->id,['predecessor_id'=>$foreignPeriod->id,'entry_kind'=>'rehire']],
            ['employee_account_links',$link->id,['identifier_id'=>$foreign->identifier_id]],
            ['employee_account_links',$link->id,['user_id'=>$this->employee->id]],
            ['labor_domain_events',$event->id,['employee_id'=>$foreign->id]],
            ['labor_domain_events',$event->id,['employer_entity_id'=>$patron->id]],
        ] as [$table,$id,$changes]){
            try {DB::transaction(fn()=>DB::table($table)->where('id',$id)->update($changes));$this->fail('Cross-tenant/typed constraint accepted invalid data');}
            catch(\Illuminate\Database\QueryException $error){$this->assertNotEmpty($error->errorInfo);}
        }
        $this->invalid(fn()=>$this->cmd('employee.create',['display_name'=>str_repeat('x',161),'number_mode'=>'automatic']),'display_name');
        $this->invalid(fn()=>$this->cmd('employer.create',['legal_name'=>'Fecha inválida','effective_on'=>'2026-02-30']),'effective_on');
    }
    public function test_t502_17_future_cancel_archive_and_down_evidence_guard(): void
    {
        $e=$this->person();$employer=$this->patron();$p=$this->periodFor($e,$employer,now()->addMonth()->format('Y-m-d'));
        $this->invalid(fn()=>$this->cmd('employee.edit',['revision'=>1,'display_name'=>$e->display_name,'status'=>'archived'],$e->id),'status');
        $this->cmd('employment.cancel',['revision'=>1],$p->id);
        $this->cmd('employee.edit',['revision'=>1,'display_name'=>$e->display_name,'status'=>'archived'],$e->id);
        $this->assertDatabaseHas('employees',['id'=>$e->id,'status'=>'archived']);$this->assertDatabaseHas('employments',['id'=>$p->id,'status'=>'cancelled']);
        $migration=require database_path('migrations/2026_11_28_000011_create_employees.php');
        try {$migration->down();$this->fail('Destructive down allowed');}catch(\RuntimeException $x){$this->assertStringContainsString('Refusing',$x->getMessage());}
    }
    public function test_t502_18_manager_employee_cannot_self_verify(): void
    {
        [, $token,$id]=$this->invitation();
        app(\App\Identity\EmployeeInvitations::class)->consume($token,$this->responsible,['current_password'=>'password']);
        $e=$this->person($id->id);$g=DB::table('employee_access_grants')->where('user_id',$this->responsible->id)->where('organization_id',$e->organization_id)->first();
        $this->denied(fn()=>$this->cmd('account.propose',['revision'=>1,'identifier_revision'=>$id->fresh()->revision,'grant_revision'=>$g->revision,'verification_method'=>'in_person'],$e->id));
    }
}

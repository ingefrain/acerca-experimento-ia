<?php

namespace Tests\Concerns;

use App\Attendance\{LaborDomain,LaborPolicy};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait CreatesLaborDomain
{
    use CreatesEmployeeIdentity;

    protected function laborFixtures(): void
    {
        $this->identityFixtures(); config(['attendance.labor_enabled'=>true]);
        foreach([$this->employerA,$this->employerB] as $org) {
            $manager=DB::table('employee_access_managers')->where('organization_id',$org->id)->where('user_id',$this->responsible->id)->first();
            foreach(LaborPolicy::CAPABILITIES as $cap) {
                $id=DB::table('labor_management_permissions')->insertGetId(['organization_id'=>$org->id,'manager_user_id'=>$this->responsible->id,
                    'capability'=>$cap,'scope_type'=>'organization','manager_authorized_at'=>$manager->authorized_at,'granted_by'=>$this->dual->id,'granted_at'=>now(),
                    'revision'=>1,'created_by'=>$this->dual->id,'updated_by'=>$this->dual->id,'created_at'=>now(),'updated_at'=>now()]);
                DB::table('labor_domain_events')->insert(['organization_id'=>$org->id,'actor_user_id'=>$this->dual->id,'permission_id'=>$id,
                    'created_at'=>now(),'subject_revision'=>1,'action'=>'permission_granted','reason_code'=>'isolated_fixture',
                    'command_id'=>(string)Str::uuid(),'event_index'=>0,'request_digest'=>hash('sha256',$org->id.$cap),'after_data'=>json_encode(['capability'=>$cap])]);
            }
        }
    }
    protected function cmd(string $op,array $data=[],?int $target=null,?int $org=null,?\App\Models\User $actor=null): array
    {
        return app(LaborDomain::class)->execute($actor??$this->responsible,$org??$this->employerA->id,$op,$data+['command_id'=>(string)Str::uuid()],$target);
    }
    protected function patron(string $name='Patronal Alfa Uno',?int $org=null): object
    {
        $r=$this->cmd('employer.create',['legal_name'=>$name,'effective_on'=>'2020-01-01'],org:$org);
        return DB::table('employer_entities')->find($r[0]['subject']);
    }
    protected function person(?int $identifier=null,?int $org=null): object
    {
        $r=$this->cmd('employee.create',['display_name'=>'Persona laboral ficticia','number_mode'=>$identifier?'reservation':'automatic']+($identifier?['identifier_id'=>$identifier]:[]),org:$org);
        return DB::table('employees')->find($r[0]['subject']);
    }
    protected function periodFor(object $e,object $patron,string $start='2025-01-01',?string $concurrency=null): object
    {
        $r=$this->cmd('employment.create',['revision'=>$e->revision,'employer_entity_id'=>$patron->id,'starts_on'=>$start,'calendar_timezone'=>'America/Mexico_City','concurrency_reason'=>$concurrency],$e->id,$e->organization_id);
        return DB::table('employments')->find($r[0]['subject']);
    }
    protected function linkPerson(): array
    {
        $user=$this->newIdentity(username:'persona.laboral');
        $identifier=DB::table('employee_access_identifiers')->where('organization_id',$this->employerA->id)->where('user_id',$user->id)->first();
        $e=$this->person($identifier->id);
        $grant=DB::table('employee_access_grants')->where('organization_id',$e->organization_id)->where('user_id',$user->id)->first();
        $r=$this->cmd('account.propose',['revision'=>$e->revision,'identifier_revision'=>$identifier->revision,'grant_revision'=>$grant->revision,'verification_method'=>'in_person'],$e->id);
        return [$e,$user,DB::table('employee_account_links')->find($r[0]['subject'])];
    }
}

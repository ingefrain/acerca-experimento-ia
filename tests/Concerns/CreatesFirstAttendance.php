<?php
namespace Tests\Concerns;
use App\Attendance\{LaborAuthorities,LaborBinding,LaborCenters};
use Illuminate\Support\Facades\DB;
trait CreatesFirstAttendance {
 use CreatesLaborDomain;
 protected function flowFixtures():array {
  $this->laborFixtures();config(['attendance.portal_enabled'=>true,'attendance.privacy_enabled'=>true,'attendance.binding_enabled'=>true,'attendance.centers_enabled'=>true,'attendance.marking_enabled'=>true]);
  [$e,$u,$l]=$this->linkPerson();$employer=$this->patron();$period=$this->periodFor($e,$employer);
  $this->cmd('own.accept',['revision'=>$l->revision,'current_password'=>'IdentityPassword2026'],$l->id,actor:$u);
  DB::table('labor_onboarding_operators')->insert(['organization_id'=>$e->organization_id,'user_id'=>$this->dual->id,'expires_at'=>now()->addDays(3)]);
  $authorities=[];
  foreach(['privacy.manage','binding.manage','binding.configure','centers.manage','attendance.review','authority.delegate'] as $cap)$authorities[$cap]=app(LaborAuthorities::class)->grant($this->dual,$e->organization_id,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Comprobación ficticia independiente']);
  $centers=app(LaborCenters::class);$center=$centers->create($this->responsible,$e->organization_id,['employer_entity_id'=>$employer->id,'kind'=>'work','name'=>'Obra Horizonte · Ficticia']);
  $point=$centers->point($this->responsible,$e->organization_id,$center,'Acceso norte');
  $plate=$centers->plate($this->responsible,$e->organization_id,$point);
  $policy=$centers->policy($this->responsible,$e->organization_id,$period->id,'specific');
  $assignment=$centers->assign($this->responsible,$e->organization_id,$period->id,$center,'2025-01-01');
  $binding=app(LaborBinding::class);$request=$binding->request($u,$e->organization_id,['employment_id'=>$period->id,'center_id'=>$center,'browser_label'=>'Teléfono ficticio','confirm'=>true]);
  $binding->decide($this->responsible,$e->organization_id,$request['request_id'],true);
  $credential=$binding->consume($u,$e->organization_id,$request['request_id'],$request['nonce']);
  return compact('e','u','l','employer','period','center','point','plate','policy','assignment','authorities','credential');
 }
}

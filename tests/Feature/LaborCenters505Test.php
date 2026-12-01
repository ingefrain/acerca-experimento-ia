<?php
namespace Tests\Feature;
use App\Attendance\{LaborCenters,LaborControl,LaborAuthorities,LaborBinding};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesFirstAttendance;
use Tests\TestCase;
class LaborCenters505Test extends TestCase {
 use RefreshDatabase,CreatesFirstAttendance;
 private function denied(callable $f,int $code):void{try{$f();$this->fail('Expected denial');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $x){$this->assertSame($code,$x->getStatusCode());}}
 public function test_points_distinct_from_plates_and_history_survives_reassignment():void {
  extract($this->flowFixtures());$s=app(LaborCenters::class);
  $p2=$s->point($this->responsible,$e->organization_id,$center,'Acceso sur');
  $old=LaborCenters::publicPlate($plate->public_id)[1];
  $s->plate($this->responsible,$e->organization_id,$p2,$plate->id);
  $new=LaborCenters::publicPlate($plate->public_id)[1];
  $this->assertNotSame($old->id,$new->id);$this->assertSame($p2,$new->point_id);
  $this->assertSame($point,DB::table('labor_plate_assignments')->find($old->id)->point_id);
  $this->assertNotNull(DB::table('labor_plate_assignments')->find($old->id)->closed_at);
  $this->denied(fn()=>$s->plate($this->responsible,$this->employerB->id,$p2,$plate->id),404);
 }
 public function test_both_center_modes_and_revocation_no_redundant_assignment():void {
  extract($this->flowFixtures());$s=app(LaborCenters::class);$c=LaborControl::row('labor_centers',$e->organization_id,$center,false);
  $this->assertSame($assignment,DB::transaction(fn()=>LaborCenters::authorize($period,$c))[1]->id);
  $s->revokeAssignment($this->responsible,$e->organization_id,$assignment);
  $this->denied(fn()=>DB::transaction(fn()=>LaborCenters::authorize($period,$c)),403);
  $s->policy($this->responsible,$e->organization_id,$period->id,'any_active');
  $this->assertNull(DB::transaction(fn()=>LaborCenters::authorize($period,$c))[1]);
  $s->close($this->responsible,$e->organization_id,$center);
  $c=LaborControl::row('labor_centers',$e->organization_id,$center,false);
  $this->denied(fn()=>DB::transaction(fn()=>LaborCenters::authorize($period,$c)),403);
 }
 public function test_resident_scope_can_approve_only_authorized_center_and_employee():void {
  extract($this->flowFixtures());$resident=$this->employee;
  $id=app(LaborAuthorities::class)->grant($this->responsible,$e->organization_id,['user_id'=>$resident->id,'capability'=>'binding.manage','parent_id'=>$authorities['binding.manage'],'employer_entity_id'=>$employer->id,'center_id'=>$center,'employee_id'=>$e->id,'expires_at'=>now()->addHours(2)->toIso8601String(),'verified_reference'=>'Residente ficticio limitado']);
  $s=app(LaborBinding::class);$r=$s->request($u,$e->organization_id,['employment_id'=>$period->id,'center_id'=>$center,'browser_label'=>'Segundo teléfono','confirm'=>true]);
  $s->decide($resident,$e->organization_id,$r['request_id'],true);
  $this->assertSame($resident->id,DB::table('labor_binding_requests')->find($r['request_id'])->approved_by);
  $r=$s->request($u,$e->organization_id,['employment_id'=>$period->id,'browser_label'=>'Fuera de centro','confirm'=>true]);
  $this->denied(fn()=>$s->decide($resident,$e->organization_id,$r['request_id'],true),403);
  $this->assertNull(LaborControl::authority($resident,$e->organization_id,'employee.view'));
  app(LaborAuthorities::class)->revoke($this->responsible,$e->organization_id,$id);
  $this->assertNull(LaborControl::authority($resident,$e->organization_id,'binding.manage',$employer->id,$center,$e->id));
 }
 public function test_composite_fk_rejects_cross_tenant_point():void {
  extract($this->flowFixtures());
  $this->expectException(\Illuminate\Database\QueryException::class);
  DB::table('labor_points')->insert(['organization_id'=>$this->employerB->id,'employer_entity_id'=>$employer->id,'center_id'=>$center,'name'=>'No permitido','created_at'=>now()]);
 }
}

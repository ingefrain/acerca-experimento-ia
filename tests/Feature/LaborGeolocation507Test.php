<?php
namespace Tests\Feature;
use App\Attendance\{LaborAuthorities,LaborGeolocation,LaborAttendance,LaborCenters};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesFirstAttendance;
use Tests\TestCase;
class LaborGeolocation507Test extends TestCase {
 use RefreshDatabase,CreatesFirstAttendance;
 protected function fixtures():array {
  $f=$this->flowFixtures();$org=$f['e']->organization_id;config(['attendance.geolocation_enabled'=>true]);
  foreach(LaborGeolocation::CAPS as $cap)app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Geo fixture authority']);
  app(LaborGeolocation::class)->configure($this->responsible,$org,$this->policy());
  app(LaborGeolocation::class)->fence($this->responsible,$org,['policy_id'=>\App\Attendance\LaborGeolocation::policy($f['e']->organization_id)->id,'center_id'=>$f['center'],'latitude'=>19.4326,'longitude'=>-99.1332,'radius'=>100]);return $f;
 }
 protected function policy():array {return ['mode'=>'required','min_radius'=>20,'max_radius'=>500,'max_accuracy'=>50,'max_age'=>60,'timeout_seconds'=>10];}
 protected function data(array $f,string $kind='entry'):array {
  $a=LaborCenters::publicPlate($f['plate']->public_id)[1];$org=$f['e']->organization_id;
  return ['context'=>LaborAttendance::context($org,$f['e']->id,$f['l']->id),'command_id'=>(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>$a->id,'kind'=>$kind,'geo'=>['status'=>'ok','token'=>LaborGeolocation::context($org,$f['period']->id,$a->id,$f['center'],$f['point'])['token'],'latitude'=>19.4326,'longitude'=>-99.1332,'accuracy'=>5,'acquired_at'=>now()->toIso8601String()]];
 }
 protected function mark(array $f,array $d):object{return app(LaborAttendance::class)->mark($f['e']->organization_id,$f['credential']['secret'],$d);}
 public function test_interior_cycle_and_retry_preserves_original_version():void {
  $f=$this->fixtures();$d=$this->data($f);$a=$this->mark($f,$d);$this->assertSame('applied',$a->result);
  app(LaborGeolocation::class)->fence($this->responsible,$f['e']->organization_id,['policy_id'=>\App\Attendance\LaborGeolocation::policy($f['e']->organization_id)->id,'center_id'=>$f['center'],'latitude'=>20,'longitude'=>-99,'radius'=>100]);
  $this->assertSame($a->id,$this->mark($f,$d)->id);$this->assertDatabaseCount('labor_geo_evidence',1);$this->assertSame('interior',DB::table('labor_geo_evidence')->value('evaluation'));
  $d['geo']['accuracy']=6;$this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);$this->mark($f,$d);
 }
 public function test_exterior_accuracy_denied_stale_missing_and_overlap_preserve_declarations():void {
  $f=$this->fixtures();$cases=[['latitude'=>20],['accuracy'=>100],['status'=>'denied'],['acquired_at'=>now()->subMinutes(2)->toIso8601String()],['latitude'=>19.43345,'accuracy'=>30]];
  foreach($cases as $change){$d=$this->data($f);$d['geo']=array_replace($d['geo'],$change);$this->assertSame('pending_review',$this->mark($f,$d)->result);}
  $d=$this->data($f);unset($d['geo']);$this->assertSame('pending_review',$this->mark($f,$d)->result);
  $this->assertSame(0,DB::table('labor_attendance_streams')->value('revision'));$this->assertDatabaseCount('labor_attendance_commands',6);$this->assertDatabaseCount('labor_geo_evidence',6);
 }
 public function test_policy_off_does_not_capture_or_request_location():void {
  $f=$this->fixtures();$org=$f['e']->organization_id;app(LaborGeolocation::class)->configure($this->responsible,$org,array_replace($this->policy(),['mode'=>'off']));
  $this->assertNull(LaborGeolocation::context($org,$f['period']->id,1,$f['center'],$f['point']));
  $d=$this->dataWithoutGeo($f);$this->assertSame('applied',$this->mark($f,$d)->result);$this->assertDatabaseCount('labor_geo_evidence',0);
 }
 private function dataWithoutGeo(array $f):array{return ['context'=>LaborAttendance::context($f['e']->organization_id,$f['e']->id,$f['l']->id),'command_id'=>(string)Str::uuid(),'employment_id'=>$f['period']->id,'plate'=>$f['plate']->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($f['plate']->public_id)[1]->id,'kind'=>'entry'];}
 public function test_changed_limits_never_resize_fence_and_require_review():void {
  $f=$this->fixtures();$org=$f['e']->organization_id;app(LaborGeolocation::class)->configure($this->responsible,$org,array_replace($this->policy(),['max_radius'=>80]));
  $this->assertSame('pending_review',$this->mark($f,$this->data($f))->result);$this->assertSame('fence_requires_review',DB::table('labor_geo_evidence')->value('reason'));$this->assertEquals(100,DB::table('labor_geo_circles')->value('radius'));
 }
 public function test_only_scoped_authority_can_configure_and_foreign_tenant_is_denied():void {
  $f=$this->fixtures();$org=$f['e']->organization_id;
  foreach([$f['u'],$this->dual] as $u){try{app(LaborGeolocation::class)->fence($u,$org,['policy_id'=>\App\Attendance\LaborGeolocation::policy($f['e']->organization_id)->id,'center_id'=>$f['center'],'latitude'=>19,'longitude'=>-99,'radius'=>100]);$this->fail();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}}
  DB::table('labor_authorities')->where('user_id',$this->responsible->id)->where('capability','geo.configure')->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);
  $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);app(LaborGeolocation::class)->fence($this->responsible,$org,['policy_id'=>\App\Attendance\LaborGeolocation::policy($f['e']->organization_id)->id,'center_id'=>$f['center'],'latitude'=>19,'longitude'=>-99,'radius'=>100]);
 }
 public function test_evidence_is_immutable_and_context_cannot_be_reused_for_another_period():void {
  $f=$this->fixtures();$d=$this->data($f);$d['geo']['token']='forged';$this->assertSame('pending_review',$this->mark($f,$d)->result);
  $this->expectException(\Illuminate\Database\QueryException::class);DB::table('labor_geo_evidence')->update(['evaluation'=>'interior']);
 }
 public function test_geo_form_and_worker_view_are_guarded():void {
  $f=$this->fixtures();$this->ownIdentity($this->responsible);$this->get(route('labor.flow.geo',$f['e']->organization_id,false))->assertOk()->assertSee('Usar mi ubicación');
  $this->withCookie(\App\Http\Controllers\LaborBindingController::cookie($f['e']->organization_id),$f['credential']['secret'])->get(route('labor.flow.mark.show',[$f['e']->organization_id,$f['plate']->public_id],false))->assertOk()->assertSee('data-geolocation',false)->assertSee('pendiente de revisión');
 }
 public function test_distance_handles_antimeridian_and_coincident_points():void {$this->assertSame(0.0,LaborGeolocation::distance(0,0,0,0));$this->assertEqualsWithDelta(222.39,LaborGeolocation::distance(0,179.999,0,-179.999),1);}

 public function test_stale_policy_form_is_rejected_and_point_fence_overrides_center():void {
  $f=$this->fixtures();$org=$f['e']->organization_id;$policy=LaborGeolocation::policy($org)->id;$input=['policy_id'=>$policy,'center_id'=>$f['center'],'point_id'=>$f['point'],'latitude'=>20,'longitude'=>-99,'radius'=>100];app(LaborGeolocation::class)->fence($this->responsible,$org,$input);
  $this->assertSame('pending_review',$this->mark($f,$this->data($f))->result);$this->assertSame('exterior',DB::table('labor_geo_evidence')->value('evaluation'));
  app(LaborGeolocation::class)->configure($this->responsible,$org,$this->policy());try{app(LaborGeolocation::class)->fence($this->responsible,$org,$input);$this->fail();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(409,$e->getStatusCode());}$this->assertDatabaseCount('labor_geo_circles',2);
 }
 public function test_resident_limited_to_center_cannot_change_policy_or_other_center():void {
  $f=$this->fixtures();$org=$f['e']->organization_id;$ids=DB::table('labor_authorities')->where('organization_id',$org)->where('user_id',$this->responsible->id)->whereIn('capability',LaborGeolocation::CAPS)->pluck('id');foreach($ids as $id)app(LaborAuthorities::class)->revoke($this->dual,$org,$id);
  app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>'geo.configure','employer_entity_id'=>$f['employer']->id,'center_id'=>$f['center'],'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Residente acotado ficticio']);
  $c=app(LaborCenters::class)->create($this->responsible,$org,['employer_entity_id'=>$f['employer']->id,'kind'=>'work','name'=>'Otra obra ficticia']);foreach([fn()=>app(LaborGeolocation::class)->configure($this->responsible,$org,$this->policy()),fn()=>app(LaborGeolocation::class)->fence($this->responsible,$org,['policy_id'=>LaborGeolocation::policy($org)->id,'center_id'=>$c,'latitude'=>19,'longitude'=>-99,'radius'=>100])] as $call){try{$call();$this->fail();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}}
 }
 public function test_cross_tenant_fence_reference_is_rejected_by_database():void {
  $f=$this->fixtures();$org=$f['e']->organization_id;$this->expectException(\Illuminate\Database\QueryException::class);DB::table('labor_geo_circles')->insert(['organization_id'=>$this->employerB->id,'employer_entity_id'=>$f['employer']->id,'center_id'=>$f['center'],'latitude'=>19,'longitude'=>-99,'radius'=>100,'policy_id'=>LaborGeolocation::policy($org)->id,'actor_user_id'=>$this->responsible->id,'created_at'=>now()]);
 }
}

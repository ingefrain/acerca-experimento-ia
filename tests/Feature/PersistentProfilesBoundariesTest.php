<?php
namespace Tests\Feature;
use App\Attendance\{LaborControl,LaborAuthorities};
use App\Attendance\Security\{ProfileAccess,Authorization};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSecurityProfiles;
use Tests\TestCase;
class PersistentProfilesBoundariesTest extends TestCase {
 use RefreshDatabase,CreatesSecurityProfiles;
 public function test_p22_latest_start_is_checked_without_favorable_cache():void {
  $f=$this->fixture();$o=$f['e']->organization_id;$r=$this->runCommand($f,['action'=>'designate','confirm_administration'=>true]);$other=$this->account($o);$this->runCommand($f,['user_ids'=>[$other->id]],$f['u']);$child=$this->effective($other,$o);$this->assertNotNull($child);
  DB::table('labor_profile_assignments')->where('id',$r['assignment_ids'][0])->update(['starts_at'=>now()->addHour()]);$this->assertNull($this->effective($other,$o));$this->travel(61)->minutes();$this->assertNotNull($this->effective($other,$o));
 }
 public function test_independent_indefinite_origin_is_selected_over_earlier_finite_source():void {
  $f=$this->fixture();$o=$f['e']->organization_id;$this->runCommand($f,['action'=>'designate','confirm_administration'=>true]);$other=$this->account($o);
  // Fixture responsible already owns earlier finite operational grants.
  $this->runCommand($f,['template'=>'responsible','user_ids'=>[$this->responsible->id]]);$this->runCommand($f,['template'=>'access_administrator','user_ids'=>[$this->responsible->id]]);
  $r=$this->runCommand($f,['user_ids'=>[$other->id]],$this->responsible);$this->assertNull(Authorization::until($this->effective($other,$o)));$this->assertNotEmpty($r['authority_ids']);
 }
 public function test_p07_p24_database_rejects_foreign_sources_and_evidence_is_immutable():void {
  $f=$this->fixture();$o=$f['e']->organization_id;$r=$this->runCommand($f);$source=(array)DB::table('labor_authority_sources')->where('authority_id',$r['authority_ids'][0])->first();unset($source['id']);$source['organization_id']=$this->employerB->id;$source['projection_key']=hash('sha256','invalid tenant');$this->denied509(fn()=>DB::transaction(fn()=>DB::table('labor_authority_sources')->insert($source)));
  $this->denied509(fn()=>DB::transaction(fn()=>DB::table('labor_authorization_decisions')->where('resource_type','profile_assignment')->delete()));foreach(DB::table('labor_authorization_decisions')->get() as $d)$this->assertSame(hash('sha256',$d->decision_json),$d->snapshot_hash);
 }
 public function test_p46_p60_exact_200_people_and_10000_affected_sources_then_excess_are_atomic():void {
  $f=$this->fixture();$o=$f['e']->organization_id;$ids=[];for($i=0;$i<200;$i++)$ids[]=$this->account($o)->id;
  $profiles=[];for($i=0;$i<20;$i++)$profiles[]=$this->custom($f,['employee.view'],'Consulta ficticia '.($i+1));
  $queryCount=0;DB::listen(function()use(&$queryCount){$queryCount++;});$start=microtime(true);$r=$this->runCommand($f,['profile_id'=>$profiles[0],'user_ids'=>$ids]);$assignmentMs=(microtime(true)-$start)*1000;$assignmentQueries=$queryCount;$this->assertCount(200,$r['assignment_ids']);
  // Historical dependents are seeded in batches; no owner grants are converted.
  $parents=DB::table('labor_authorities')->whereIn('id',$r['authority_ids'])->orderBy('id')->get();$rows=[];
  for($i=0;$i<9801;$i++){$a=(array)$parents[$i%200];unset($a['id']);$a['parent_id']=$parents[$i%200]->id;$a['user_id']=$ids[($i+1)%200];$a['granted_by']=$parents[$i%200]->user_id;$a['origin_kind']='individual_legacy';$rows[]=$a;if(count($rows)===100){DB::table('labor_authorities')->insert($rows);$rows=[];}}if($rows)DB::table('labor_authorities')->insert($rows);
  $n=DB::table('labor_access_changes')->count();$withdraw=$this->input($f,['action'=>'withdraw','assignment_ids'=>$r['assignment_ids']]);$service=app(ProfileAccess::class);$this->denied509(fn()=>$service->preview($this->dual,$o,$withdraw),422);$this->assertDatabaseCount('labor_access_changes',$n);$this->assertSame(200,DB::table('labor_profile_assignments')->whereNull('revoked_at')->count());
  $last=DB::table('labor_authorities')->whereNotNull('parent_id')->max('id');DB::table('labor_authorities')->where('id',$last)->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);
  $samples=[];for($i=0;$i<3;$i++){$queryCount=0;$start=microtime(true);$review=$service->preview($this->dual,$o,$withdraw);$samples[]=['ms'=>round((microtime(true)-$start)*1000,3),'queries'=>$queryCount];$this->assertCount(200,$review['plan']['users']);$this->assertSame(10000,count($review['plan']['remove'])+count($review['plan']['dependent_authorities']));}
  $queryCount=0;$start=microtime(true);$service->execute($this->dual,$o,$review['token']);$critical=round((microtime(true)-$start)*1000,3);$this->assertSame(0,DB::table('labor_profile_assignments')->whereNull('revoked_at')->count());$this->assertFalse(Authorization::live(DB::table('labor_authorities')->where('id','<',$last)->whereNotNull('parent_id')->orderByDesc('id')->first()));
  echo "\nPROPAGATION_METRICS ".json_encode(['driver'=>DB::getDriverName(),'users'=>200,'profiles'=>20,'affected_sources'=>10000,'projected_roots'=>200,'historical_dependents'=>9800,'assignment_ms'=>round($assignmentMs,3),'assignment_queries'=>$assignmentQueries,'review_samples'=>$samples,'critical_ms'=>$critical,'critical_queries'=>$queryCount,'excess_10001_rejected'=>true])."\n";
 }
 public function test_interrupted_confirmation_can_retry_same_command_without_partial_change():void {
  $f=$this->fixture();$o=$f['e']->organization_id;$s=app(ProfileAccess::class);$review=$s->preview($this->dual,$o,$this->input($f));$armed=true;$attempts=0;
  DB::listen(function($q)use(&$armed,&$attempts){if(str_starts_with($q->sql,'insert into "labor_access_changes"')){$attempts++;if($armed){$armed=false;throw new \RuntimeException('Injected interruption before commit');}}});
  try{$s->execute($this->dual,$o,$review['token']);$this->fail('Missing interruption');}catch(\RuntimeException $e){$this->assertSame('Injected interruption before commit',$e->getMessage());}
  $this->assertDatabaseCount('labor_access_changes',0);$r=$s->execute($this->dual,$o,$review['token']);$this->assertSame($r,$s->execute($this->dual,$o,$review['token']));$this->assertSame(2,$attempts);$this->assertDatabaseCount('labor_access_changes',1);$this->assertCount(1,$r['assignment_ids']);
 }

 public function test_shared_ancestry_is_compact_and_rechecked_after_revocation():void {
  $f=$this->fixture();$o=$f['e']->organization_id;$p=$this->custom($f,['employee.view','authority.delegate',...Authorization::MANAGEMENT],'Delegación de consulta ficticia');$first=$this->runCommand($f,['profile_id'=>$p]);$actor=$f['u'];
  for($i=0;$i<8;$i++){$next=$this->account($o);$this->runCommand($f,['profile_id'=>$p,'user_ids'=>[$next->id]],$actor);$actor=$next;}
  $a=$this->effective($actor,$o);$this->assertNotNull($a);$proof=Authorization::proof($a);$this->assertLessThan(100000,strlen(json_encode($proof)));$this->assertNull(Authorization::until($a));$this->runCommand($f,['action'=>'withdraw','assignment_ids'=>$first['assignment_ids']]);$this->assertNull($this->effective($actor,$o));
 }
}

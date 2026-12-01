<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSchedules509;
use Tests\TestCase;
class PersistentProfilesUpgradeTest extends TestCase {
 use CreatesSchedules509;
 protected function tearDown():void{try{if($this->app)$this->artisan('migrate:fresh',['--force'=>true])->assertExitCode(0);}finally{parent::tearDown();}}
 public function test_p41_upgrade_91_to_94_preserves_ids_receipts_foreign_keys_and_next_sequence():void {
  $this->assertIsolatedDatabase();$old=collect(glob(database_path('migrations/*.php')))->filter(fn($p)=>basename($p)<'2026_11_30_000031')->map(fn($p)=>'database/migrations/'.basename($p))->values()->all();$this->assertCount(91,$old);$this->artisan('migrate:fresh',['--force'=>true,'--path'=>$old])->assertExitCode(0);
  $f=$this->schedulesFixture();$this->mark509($f,'entry');$this->mark509($f,'break_start');$before=[];foreach(['labor_authorities','labor_attendance_commands','labor_attendance_streams','labor_browser_credentials','labor_control_events','employee_access_grants'] as $t)$before[$t]=DB::table($t)->orderBy($t==='labor_attendance_streams'?'employment_id':'id')->get()->map(fn($r)=>(array)$r)->all();$max=DB::table('labor_authorities')->max('id');
  $this->artisan('migrate',['--force'=>true])->assertExitCode(0);$this->assertSame(94,DB::table('migrations')->count());foreach($before as $t=>$rows){$actual=DB::table($t)->orderBy($t==='labor_attendance_streams'?'employment_id':'id')->get()->map(function($r)use($t){$r=(array)$r;if($t==='labor_authorities'){unset($r['origin_kind'],$r['employment_id']);}return $r;})->all();$this->assertSame($rows,$actual,$t);}
  foreach(['labor_security_profiles','labor_authority_sources','labor_profile_assignments','labor_authorization_decisions'] as $t)$this->assertDatabaseCount($t,0);
  $this->assertSame(count($before['labor_authorities']),DB::table('labor_authorities')->where('origin_kind','individual_legacy')->whereNotNull('expires_at')->count());
  $id=app(\App\Attendance\LaborAuthorities::class)->grant($this->dual,$f['e']->organization_id,['user_id'=>$f['u']->id,'capability'=>'employee.view','expires_at'=>null,'expiry_mode'=>'indefinite','verified_reference'=>'Concesión ficticia nueva explícita']);$this->assertGreaterThan($max,$id);$this->assertNotNull(\App\Attendance\LaborControl::authority($f['u'],$f['e']->organization_id,'employee.view'));$this->mark509($f,'break_end');$this->mark509($f,'exit');$this->assertNull(DB::table('labor_attendance_streams')->value('open_command_id'));if(DB::getDriverName()==='sqlite')$this->assertSame([],DB::select('PRAGMA foreign_key_check'));else $this->assertSame(0,(int)DB::selectOne('SELECT count(*) n FROM pg_constraint WHERE NOT convalidated')->n);
 }
}

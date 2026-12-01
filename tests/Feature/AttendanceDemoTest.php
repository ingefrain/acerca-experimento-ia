<?php
namespace Tests\Feature;
use App\Attendance\{DemoEnvironment,DemoProvisioner};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
#[\PHPUnit\Framework\Attributes\Group('sqlite-memory-contract')]
final class AttendanceDemoTest extends TestCase {
 use RefreshDatabase;
 private function manifest():array {return ['format'=>1,'mode'=>'memory','scenario'=>'constructora-horizonte','id'=>'abcdef123456','url'=>'http://localhost','password'=>'FictitiousReviewOnly!2026'];}
 public function test_provisioning_is_idempotent_and_preserves_evidence_and_scope():void {
  $m=$this->manifest();$a=app(DemoProvisioner::class)->provision($m);$b=app(DemoProvisioner::class)->provision($m);
  $this->assertFalse($a['existing']);$this->assertTrue($b['existing']);$this->assertSame($a['organization'],$b['organization']);
  $this->assertDatabaseCount('organizations',1);$this->assertDatabaseCount('employees',3);
  $this->assertDatabaseCount('labor_centers',2);$this->assertDatabaseCount('labor_points',4);
  $this->assertDatabaseCount('labor_attendance_commands',3);$this->assertDatabaseCount('labor_privacy_versions',0);
  $this->assertSame(1,DB::table('labor_attendance_commands')->where('result','pending_review')->count());
  $resident=\App\Models\User::where('username',$a['resident'])->first();
  $this->assertNotNull(\App\Attendance\LaborControl::authority($resident,$a['organization'],'binding.manage',$a['employer'],$a['works'][0]));
  $this->assertNull(\App\Attendance\LaborControl::authority($resident,$a['organization'],'binding.manage',$a['employer'],$a['works'][1]));
  $this->assertDatabaseCount('jobs',0);
  $renewed=app(DemoProvisioner::class)->renewInvitation($m);
  $this->assertNotSame($a['invitation']['token'],$renewed['invitation']['token']);
  $this->assertNull(app(\App\Identity\EmployeeInvitations::class)->inspect($a['invitation']['token']));
  $this->assertNotNull(app(\App\Identity\EmployeeInvitations::class)->inspect($renewed['invitation']['token']));
  $this->assertDatabaseCount('users',4);
 }
 public function test_production_and_unapproved_destinations_are_rejected_before_writes():void {
  foreach([
   ['app.url'=>'https://acerca.mx'],
   ['app.url'=>'https://sub.acerca.mx'],
   ['database.connections.sqlite.database'=>'acerca_prod'],
   ['database.connections.sqlite.database'=>'acerca_dev'],
   ['database.connections.sqlite.url'=>'pgsql://example'],
  ] as $override){
   $before=config()->all();config($override);
   try {DemoEnvironment::validate($this->manifest());$this->fail('Unsafe target accepted');}
   catch(\RuntimeException $e){$this->assertSame('Destino de demostración rechazado.',$e->getMessage());}
   finally{config()->set($before);}
  }
  $this->assertDatabaseCount('organizations',0);
 }
}

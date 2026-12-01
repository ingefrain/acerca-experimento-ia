<?php
namespace Tests\Feature;
use App\Attendance\{LocalAcceptance,LaborNavigation,LaborControl,LaborPolicy,EmployeeAccessFeature};
use App\Models\{User,Organization};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class LocalAcceptanceNavigationTest extends TestCase {
 use RefreshDatabase;
 private ?string $manifest=null;
 protected function tearDown():void {if($this->manifest&&is_file($this->manifest))unlink($this->manifest);parent::tearDown();}
 private function local():User {
  $this->assertIsolatedDatabase();$u=User::factory()->superAdmin()->create(['activation_pending'=>false]);
  $this->manifest=tempnam(sys_get_temp_dir(),'acerca-nav-');file_put_contents($this->manifest,json_encode(['purpose'=>'acerca-local-acceptance-v1','kind'=>'verification','database'=>':memory:','port'=>8811]));
  app()->instance('env','local');config(['app.url'=>'http://localhost:8811','acceptance.enabled'=>true,'acceptance.manifest'=>$this->manifest,'acceptance.operator_id'=>$u->id,'attendance.enabled'=>true,'attendance.labor_enabled'=>true,'attendance.privacy_enabled'=>true,'identity.enabled'=>true]);
  $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);$this->actingAs($u)->withHeader('Origin','http://localhost');return $u;
 }
 private function company():int {$this->post('/evaluacion-local/organizaciones',['name'=>'Empresa Ficticia','code'=>'FIC','command_id'=>(string)Str::uuid(),'confirm'=>1])->assertRedirect();return (int)DB::table('labor_control_events')->where('action','acceptance.created')->value('organization_id');}
 public function test_default_does_not_grant_access_or_query_labor_tables():void {
  $u=User::factory()->superAdmin()->create();$sql=[];DB::listen(function($q)use(&$sql){$sql[]=$q->sql;});
  $this->assertFalse(LocalAcceptance::operator($u));$this->assertFalse(LaborNavigation::visible($u,null));$this->flushSession();$this->actingAs($u)->get('/evaluacion-local')->assertNotFound();$this->get('/asistencia')->assertForbidden();
  $this->assertFalse(collect($sql)->contains(fn($s)=>str_contains($s,'labor_control_events')||str_contains($s,'labor_authorities')));
 }
 public function test_create_is_explicit_idempotent_and_not_enabled():void {$u=$this->local();$data=['name'=>'Empresa Ficticia','code'=>'FIC','command_id'=>(string)Str::uuid(),'confirm'=>1];$this->post('/evaluacion-local/organizaciones',$data)->assertRedirect();$this->post('/evaluacion-local/organizaciones',$data)->assertRedirect();$this->assertSame(1,Organization::count());$this->assertSame([],EmployeeAccessFeature::organizations());$this->assertSame(0,DB::table('labor_authorities')->count());$this->assertSame([],LaborControl::navigation($u));}
 public function test_enable_and_responsible_are_separate_and_scoped():void {$operator=$this->local();$id=$this->company();$other=Organization::create(['name'=>'Otra Ficticia','slug'=>'other']);$this->post("/evaluacion-local/$id/habilitar",['confirm'=>1])->assertRedirect();$this->assertSame([$id],EmployeeAccessFeature::organizations());$this->assertFalse(EmployeeAccessFeature::allows($other->id));$this->post("/evaluacion-local/$other->id/habilitar",['confirm'=>1])->assertForbidden();$this->post("/evaluacion-local/$id/responsable",['name'=>'Responsable Ficticia','username'=>'responsable.local','password'=>'FicticiaSoloLocal123!','password_confirmation'=>'FicticiaSoloLocal123!','confirm'=>1])->assertRedirect();$u=User::where('username','responsable.local')->firstOrFail();$this->assertFalse($u->is_super_admin);$this->assertSame(0,DB::table('employees')->count());$this->assertNotNull(LaborControl::authority($u,$id,'employee.view'));$this->assertNull(LaborControl::authority($operator,$id,'employee.view'));$this->assertNull(LaborControl::authority($u,$other->id,'employee.view'));$this->flushSession();$this->actingAs($u)->get('/evaluacion-local')->assertNotFound();$this->get('/asistencia?org='.$other->id)->assertForbidden();}
 public function test_explicit_operator_and_origin_are_required():void {$this->local();$other=User::factory()->superAdmin()->create();$this->actingAs($other)->get('/evaluacion-local')->assertNotFound();$this->post('/evaluacion-local/organizaciones',[])->assertNotFound();$this->withHeader('Origin','https://elsewhere.invalid')->post('/evaluacion-local/organizaciones',[])->assertForbidden();}
 public function test_manifest_connection_and_environment_fail_closed():void {$u=$this->local();$this->assertTrue(LocalAcceptance::operator($u));config(['database.default'=>'pgsql']);$this->assertFalse(LocalAcceptance::enabled());config(['database.default'=>'sqlite','database.connections.sqlite.database'=>'acerca_dev']);$this->assertFalse(LocalAcceptance::enabled());config(['database.connections.sqlite.database'=>':memory:','app.url'=>'https://acerca.mx']);$this->assertFalse(LocalAcceptance::enabled());}
 public function test_fictitious_name_and_confirmation_are_required():void {$this->local();$this->post('/evaluacion-local/organizaciones',['name'=>'Empresa normal','code'=>'ABC','command_id'=>(string)Str::uuid()])->assertSessionHasErrors(['name','confirm']);$this->assertSame(0,Organization::count());}
 public function test_responsible_requires_prior_enable_and_no_self_upgrade():void {$this->local();$id=$this->company();$this->post("/evaluacion-local/$id/responsable",['confirm'=>1])->assertStatus(409);$this->assertSame(0,DB::table('labor_authorities')->count());}
}

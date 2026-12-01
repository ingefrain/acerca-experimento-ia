<?php
namespace Tests\Feature;
use App\Attendance\{LocalAcceptance,LaborNavigation,LaborControl,LaborPolicy,EmployeeAccessFeature};
use App\Models\{User,Organization};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class LocalAcceptanceProfilesV02Test extends TestCase {
 use RefreshDatabase;
 private ?string $manifest=null;
 protected function tearDown():void {if($this->manifest&&is_file($this->manifest))unlink($this->manifest);parent::tearDown();}
 private function local():User {
  $this->assertIsolatedDatabase();$u=User::factory()->superAdmin()->create(['activation_pending'=>false]);
  $this->manifest=tempnam(sys_get_temp_dir(),'acerca-nav-');file_put_contents($this->manifest,json_encode(['purpose'=>'acerca-local-acceptance-v1','kind'=>'verification','database'=>':memory:','port'=>8811]));
  app()->instance('env','local');config(['app.url'=>'http://localhost:8811','acceptance.enabled'=>true,'acceptance.manifest'=>$this->manifest,'acceptance.operator_id'=>$u->id,'attendance.enabled'=>true,'attendance.labor_enabled'=>true,'attendance.privacy_enabled'=>true,'identity.enabled'=>true]);
  $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);$this->actingAs($u)->withHeader('Origin','http://localhost');return $u;
 }
 private function company():int {$this->post('/evaluacion-local/organizaciones',['name'=>'Empresa Ficticia','code'=>'FIC','command_id'=>(string)Str::uuid(),'confirm'=>1])->assertRedirect();return (int)DB::table('labor_control_events')->where('action','acceptance.created')->orderByDesc('id')->value('organization_id');}

 public function test_list_modal_detail_filters_and_foreign_identity():void {
  $this->local();$id=$this->company();
  $this->get('/evaluacion-local')->assertOk()->assertSee('Nueva empresa')->assertSee('data-dialog-open="new-company"',false)->assertSee('data-row-link',false)->assertDontSee('Ver detalle')->assertDontSee('3. Designar');
  $this->get('/evaluacion-local?q=NoExiste')->assertOk()->assertDontSee('Empresa Ficticia')->assertSee('No hay empresas');
  $this->get('/evaluacion-local/'.$id)->assertOk()->assertSee('Habilitar evaluación')->assertDontSee('Designar responsable');
  $other=Organization::create(['name'=>'Fuera Ficticia','slug'=>'outside']);$this->get('/evaluacion-local/'.$other->id)->assertForbidden();
 }
 public function test_ajax_create_enable_responsible_and_minimal_defaults():void {
  $op=$this->local();$d=['name'=>'Empresa Ficticia','code'=>'NVA','command_id'=>(string)Str::uuid(),'confirm'=>1];
  $res=$this->postJson('/evaluacion-local/organizaciones',$d)->assertOk()->assertJsonPath('confirmed',true);$this->postJson('/evaluacion-local/organizaciones',$d)->assertOk();$this->assertDatabaseCount('organizations',1);$this->get($res->json('redirect'))->assertOk();$id=Organization::first()->id;
  $this->postJson("/evaluacion-local/$id/habilitar",['confirm'=>1])->assertOk()->assertJsonPath('confirmed',true);
  $this->postJson("/evaluacion-local/$id/responsable",['name'=>'Persona Ficticia','username'=>'responsable.nueva','password'=>'FicticiaSoloLocal123!','password_confirmation'=>'FicticiaSoloLocal123!','confirm'=>1])->assertOk()->assertJsonPath('confirmed',true);
  $u=User::where('username','responsable.nueva')->firstOrFail();$this->assertNotNull(LaborControl::authority($u,$id,'employee.view'));$this->assertNull(LaborControl::authority($u,$id,'adjustments.resolve'));$this->assertNull(LaborControl::authority($u,$id,'authority.delegate'));$this->assertDatabaseCount('subscriptions',0);
  $this->get('/evaluacion-local/'.$id)->assertOk()->assertSee('responsable.nueva')->assertSee('Designar otro responsable');
 }
 public function test_internal_operator_sees_explanation_without_empty_wizard():void {
  $this->local();$id=$this->company();$this->post("/evaluacion-local/$id/habilitar",['confirm'=>1]);
  $this->get('/asistencia?org='.$id)->assertOk()->assertSee('Continúa con la cuenta autorizada')->assertSee('Cerrar sesión y cambiar de cuenta')->assertDontSee('Sin visibilidad')->assertDontSee('0 de 0');
  $this->get(route('admin.labor.employees'))->assertForbidden();
 }
 public function test_local_notice_and_real_labor_mutation_without_subscription():void {
  $op=$this->local();$id=$this->company();$this->post("/evaluacion-local/$id/habilitar",['confirm'=>1]);
  $u=User::factory()->create(['is_active'=>true,'is_super_admin'=>false,'internal_role'=>null,'activation_pending'=>false]);$u->organizations()->attach($id,['role'=>'organization_viewer','is_active'=>true]);
  foreach(['employee.view','employee.create','access.manage'] as $cap)app(\App\Attendance\LaborAuthorities::class)->grant($op,$id,['user_id'=>$u->id,'capability'=>$cap,'expires_at'=>now()->addDay()->toIso8601String(),'verified_reference'=>'Comprobación ficticia local']);
  $this->actingAs($u)->withSession(['organization_id'=>$id]);
  $this->get('/asistencia?org='.$id)->assertOk()->assertSee('Evaluación local habilitada')->assertDontSee('No tienes una suscripción asignada');
  $this->get(route('admin.home'))->assertRedirect(route('admin.dashboard'));$this->get(route('admin.dashboard'))->assertOk()->assertSee('Evaluación local habilitada')->assertDontSee('No tienes una suscripción asignada');
  $this->postJson(route('admin.labor.command.employee.create'),['context_id'=>$id,'command_id'=>(string)Str::uuid(),'display_name'=>'Empleado Ficticio','number_mode'=>'automatic'])->assertOk()->assertJsonPath('confirmed',true);
  $o=Organization::findOrFail($id);$this->assertFalse(app(\App\Services\SubscriptionStatusService::class)->canWrite($o));$this->assertDatabaseCount('subscriptions',0);
  app()->instance('env','production');$this->assertFalse(LocalAcceptance::contextEnabled($u,$id));
 }

 public function test_combined_create_enables_once_and_get_never_enables_pending():void {
  $this->local();$d=['name'=>'Combinada Ficticia','code'=>'COMBI','command_id'=>(string)Str::uuid(),'confirm'=>1,'enable_evaluation'=>1];$this->postJson('/evaluacion-local/organizaciones',$d)->assertOk();$id=Organization::first()->id;$this->assertSame([$id],LocalAcceptance::organizations());$this->postJson('/evaluacion-local/organizaciones',$d)->assertOk();$this->assertSame(1,DB::table('labor_control_events')->where('action','acceptance.enabled')->count());$this->assertDatabaseCount('labor_onboarding_operators',1);
  $pending=$this->company();$this->get('/evaluacion-local/'.$pending)->assertOk();$this->assertNotContains($pending,LocalAcceptance::organizations());$this->postJson('/evaluacion-local/'.$pending.'/habilitar',['confirm'=>1])->assertOk();$this->assertContains($pending,LocalAcceptance::organizations());
 }
 public function test_combined_enable_failure_rolls_back_company_and_audit():void {
  $this->local();DB::unprepared("CREATE TRIGGER reject_test_operator BEFORE INSERT ON labor_onboarding_operators BEGIN SELECT RAISE(ABORT,'fictitious test failure'); END");
  $this->postJson('/evaluacion-local/organizaciones',['name'=>'Fallida Ficticia','code'=>'FAIL','command_id'=>(string)Str::uuid(),'confirm'=>1,'enable_evaluation'=>1])->assertStatus(500);$this->assertDatabaseCount('organizations',0);$this->assertDatabaseCount('labor_control_events',0);
 }

 public function test_p49_initial_access_administrator_requires_explicit_confirmation_and_only_once():void {
  $this->local();config(['attendance.security_management_enabled'=>true]);$id=$this->company();$this->postJson("/evaluacion-local/$id/habilitar",['confirm'=>1])->assertOk();
  $data=['name'=>'Administradora Ficticia','username'=>'responsable.segura','password'=>'FicticiaSoloLocal123!','password_confirmation'=>'FicticiaSoloLocal123!','confirm'=>1];
  $this->postJson("/evaluacion-local/$id/responsable",$data)->assertUnprocessable();$this->assertDatabaseCount('labor_profile_assignments',0);
  $this->postJson("/evaluacion-local/$id/responsable",$data+['confirm_access_management'=>1])->assertOk();$u=User::where('username',$data['username'])->firstOrFail();$this->assertNotNull(LaborControl::authority($u,$id,'authority.memberships.manage'));$this->assertNull(LaborControl::authority($u,$id,'adjustments.resolve'));$this->assertNull(LaborControl::authority($u,$id,'terminal.offline.recover'));$this->assertSame(2,DB::table('labor_profile_assignments')->count());
  $data['username']='segunda.segura';$this->postJson("/evaluacion-local/$id/responsable",$data+['confirm_access_management'=>1])->assertConflict();$this->assertDatabaseMissing('users',['username'=>'segunda.segura']);
 }
}

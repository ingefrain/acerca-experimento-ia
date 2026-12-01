<?php
namespace Tests\Feature;
use App\Attendance\{LaborCenters,LaborAuthorities};
use App\Attendance\Schedules\ScheduleDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesSchedules509;
use Tests\TestCase;
class LaborAdminUxV02Test extends TestCase {
 use RefreshDatabase,CreatesSchedules509;
 private function manager(array $f):static{return $this->ownIdentity($this->responsible)->withSession(['organization_id'=>$f['e']->organization_id])->withHeader('Origin','http://localhost');}
 public function test_rename_preserves_original_receipt_assignments_and_identity_with_audit():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$this->mark509($f,'entry');$original=DB::table('labor_attendance_commands')->first();$before=DB::table('labor_centers')->find($f['center']);$assignments=DB::table('labor_plate_assignments')->get()->toJson();
  app(LaborCenters::class)->rename($this->responsible,$org,$f['center'],['name'=>'Soriana Ficticia','revision'=>(string)$before->revision,'reason'=>'Corrección de escritura']);
  $this->assertSame($original->receipt_json,DB::table('labor_attendance_commands')->first()->receipt_json);$this->assertSame($assignments,DB::table('labor_plate_assignments')->get()->toJson());$this->assertDatabaseHas('labor_centers',['id'=>$f['center'],'name'=>'Soriana Ficticia','revision'=>$before->revision+1]);
  $audit=json_decode(DB::table('labor_control_events')->where('action','center.name_corrected')->value('detail'),true);$this->assertSame($before->name,$audit['before']);$this->assertSame('Soriana Ficticia',$audit['after']);
 }
 public function test_rename_conflicts_and_forbidden_scope_do_not_mutate():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$before=DB::table('labor_centers')->find($f['center']);$d=['name'=>'Corrección Ficticia','revision'=>$before->revision+1,'reason'=>'Corrección ficticia'];
  $this->denied509(fn()=>app(LaborCenters::class)->rename($this->responsible,$org,$f['center'],$d),409);$this->denied509(fn()=>app(LaborCenters::class)->rename($f['u'],$org,$f['center'],array_replace($d,['revision'=>$before->revision])),403);$this->assertSame($before->name,DB::table('labor_centers')->value('name'));
 }
 public function test_async_center_response_is_confirmed_only_after_persistence():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$this->manager($f);$res=$this->postJson(route('labor.flow.centers.mutate',$org),['operation'=>'center','employer_entity_id'=>$f['employer']->id,'kind'=>'work','name'=>'Sorana Ficticia'])->assertOk()->assertJsonPath('confirmed',true);$this->assertDatabaseHas('labor_centers',['organization_id'=>$org,'name'=>'Sorana Ficticia']);$this->get($res->json('redirect'))->assertOk()->assertSee('Editar obra')->assertSee('data-admin-dialog',false);
 }
 public function test_center_validation_and_foreign_detail_are_safe():void {
  $f=$this->schedulesFixture();$this->manager($f);$this->postJson(route('labor.flow.centers.mutate',$f['e']->organization_id),['operation'=>'center','name'=>'','kind'=>'work','employer_entity_id'=>$f['employer']->id])->assertUnprocessable()->assertJsonValidationErrors('name');$this->assertDatabaseCount('labor_centers',1);$this->get(route('labor.flow.center',[$this->employerB->id,$f['center']]))->assertForbidden();
 }
 public function test_employee_json_retries_reuse_domain_command_and_validate_fields():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$this->manager($f);$before=DB::table('employees')->count();$d=['context_id'=>$org,'command_id'=>(string)Str::uuid(),'display_name'=>'Alicia Ficticia','number_mode'=>'automatic'];
  $this->postJson(route('admin.labor.command.employee.create'),$d)->assertOk()->assertJsonPath('confirmed',true);$this->postJson(route('admin.labor.command.employee.create'),$d)->assertOk();$this->assertSame($before+1,DB::table('employees')->count());$d['command_id']=(string)Str::uuid();$d['display_name']='';$this->postJson(route('admin.labor.command.employee.create'),$d)->assertUnprocessable()->assertJsonValidationErrors('display_name');
 }
 public function test_employee_list_is_alphabetic_searchable_and_contextual():void {
  $f=$this->schedulesFixture();$this->cmd('employee.create',['display_name'=>'Zulema Ficticia','number_mode'=>'automatic']);$this->cmd('employee.create',['display_name'=>'Adriana Ficticia','number_mode'=>'automatic']);$this->manager($f);
  $this->get(route('admin.labor.employees'))->assertOk()->assertSeeInOrder(['Adriana Ficticia','Zulema Ficticia'])->assertSee('Nuevo empleado')->assertSee('data-admin-filter',false)->assertSee('Fecha de ingreso a la empresa')->assertSee('Sin relación por ahora');
  $this->get(route('admin.labor.employees',['q'=>'Adriana']))->assertOk()->assertSee('Adriana Ficticia')->assertDontSee('Zulema Ficticia');
 }
 public function test_schedule_json_save_keeps_seal_and_original_idempotence():void {
  $f=$this->schedulesFixture();$org=$f['e']->organization_id;$this->manager($f);$d=$this->command509($f,['employment_ids'=>[]]);$payload=ScheduleDefinition::json($d);$review=app(\App\Attendance\Schedules\LaborSchedules::class)->preview($this->responsible,$org,$d);
  $this->postJson(route('labor.schedules.save',$org),['payload'=>$payload,'preview'=>$review['token']])->assertOk()->assertJsonPath('confirmed',true);$this->postJson(route('labor.schedules.save',$org),['payload'=>$payload,'preview'=>$review['token']])->assertOk();$this->assertDatabaseCount('labor_schedule_versions',1);
 }
 public function test_qr_consultation_creates_no_marks_and_personal_portal_has_no_admin_toast():void {
  $f=$this->schedulesFixture();$this->manager($f);$this->get(route('labor.flow.center',[$f['e']->organization_id,$f['center']]))->assertOk()->assertSee('Ver QR / NFC')->assertSee('target="_blank"',false);$this->get(route('labor.plate',$f['plate']->public_id))->assertOk();$this->assertDatabaseCount('labor_attendance_commands',0);
  $this->ownIdentity($f['u'])->get(route('labor.schedules.own',$f['e']->organization_id))->assertOk()->assertDontSee('data-admin-toasts',false);
 }
 public function test_ordinary_confirmation_is_single_scoped_toast():void {
  $f=$this->schedulesFixture();$this->manager($f);$res=$this->withSession(['status'=>'ÉxitoV02Unico'])->get(route('labor.flow.centers',$f['e']->organization_id))->assertOk()->assertSee('data-admin-toasts',false);$this->assertSame(1,substr_count($res->getContent(),'ÉxitoV02Unico'));
 }
 public function test_reconciliation_uses_admin_shell_without_changing_authorization():void {
  $f=$this->schedulesFixture();config(['attendance.offline_enabled'=>true,'attendance.incidents_enabled'=>true]);$org=$f['e']->organization_id;$this->manager($f);
  $this->get(route('labor.offline.review',$org))->assertForbidden();
  foreach(['adjustments.propose','incidents.view'] as $cap)app(LaborAuthorities::class)->grant($this->dual,$org,['user_id'=>$this->responsible->id,'capability'=>$cap,'expires_at'=>now()->addDays(7)->toIso8601String(),'verified_reference'=>'Revisión ficticia V02']);
  $this->get(route('labor.offline.review',$org))->assertOk()->assertSee('data-review-org',false)->assertSee('admin-offline-review')->assertSee('laboral-offline/review.js')->assertDontSee('serviceWorker.register',false);
 }

 public function test_employee_pagination_and_origin_denial_keep_scope():void {
  $f=$this->schedulesFixture();for($i=1;$i<=22;$i++)$this->cmd('employee.create',['display_name'=>sprintf('Persona ficticia %02d',$i),'number_mode'=>'automatic']);$this->manager($f);
  $this->get(route('admin.labor.employees',['q'=>'Persona ficticia','page'=>2]))->assertOk()->assertSee('Persona ficticia 21')->assertSee('Persona ficticia 22')->assertDontSee('Persona ficticia 01');
  $count=DB::table('labor_centers')->count();$this->withHeader('Origin','https://foreign.invalid')->postJson(route('labor.flow.centers.mutate',$f['e']->organization_id),['operation'=>'center','employer_entity_id'=>$f['employer']->id,'name'=>'No debe existir','kind'=>'work'])->assertForbidden();$this->assertDatabaseCount('labor_centers',$count);
 }

}

<?php
namespace Tests\Feature;
use App\Attendance\{LaborPrivacy,LaborBinding,LaborAuthorities,LaborAttendance,LaborCenters};
use App\Http\Controllers\LaborBindingController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesFirstAttendance;
use Tests\TestCase;
class FirstAttendanceViewsTest extends TestCase {
 use RefreshDatabase,CreatesFirstAttendance;
 private function export(string $name,$r):void {
  if(getenv('FLOW506_EXPORT')!=='1')return;
  $dir=base_path('docs/asistencia/evidencias/506-ui');if(!is_dir($dir))mkdir($dir,0777,true);
  $html=preg_replace('/(name="_token" value=")[^"]*/','$1fixture-only',$r->getContent());
  $html=preg_replace('/<script[^>]*data-presence[^>]*><\/script>/','',$html);
  $html=preg_replace('~src="/a/[a-f0-9]{40}/qr"~','src="/docs/asistencia/evidencias/506-ui/placa-qr.png"',$html);
  $html=str_replace(['http://localhost','https://localhost'],'',$html);
  $html=preg_replace('~src="/a/[a-f0-9]{40}/qr"~','src="/docs/asistencia/evidencias/506-ui/placa-qr.png"',$html);
  file_put_contents($dir.'/'.$name.'.html',$html);
 }
 public function test_real_laravel_notice_binding_qr_entry_exit_and_review_journey():void {
  extract($this->flowFixtures());$org=$e->organization_id;$privacy=app(LaborPrivacy::class);
  $this->ownIdentity($this->responsible)->withHeaders(['Origin'=>'http://localhost']);
  $url=route('labor.flow.privacy.manage',[$org,$employer->id],false);
  $r=$this->get($url)->assertOk()->assertSee('Falta un aviso vigente');$this->export('privacidad-requisitos',$r);
  $this->post(route('labor.flow.privacy.save',[$org,$employer->id],false),['revision'=>0,'title'=>'Aviso ficticio de Obra Horizonte','text'=>"# Documento ficticio de laboratorio\nEste aviso sólo comprueba el flujo. **No es un texto jurídico definitivo.**",'effective_at'=>now()->subMinute()->toIso8601String()])->assertRedirect();
  $r=$this->get($url)->assertOk()->assertSee('Hay un borrador sin publicar')->assertSee('Guardar borrador')->assertSee('Publicar versión');$this->export('privacidad-editor',$r);
  $this->post(route('labor.flow.privacy.publish',[$org,$employer->id],false),['revision'=>1,'confirm'=>true])->assertRedirect();
  $v=DB::table('labor_privacy_versions')->first();$r=$this->get($url)->assertOk()->assertSee('Aviso vigente')->assertSee('Historial de versiones');$this->export('privacidad-administracion',$r);
  $this->get($url.'?clone='.$v->id)->assertOk()->assertSee('Documento ficticio de laboratorio');
  $this->ownIdentity($u);
  $this->get(route('labor.flow.notices',$org,false))->assertOk()->assertSee('Recepción pendiente');
  $this->get(route('labor.flow.notice',[$org,$v->id],false))->assertOk();$this->assertDatabaseCount('labor_privacy_receipts',0);
  $this->post(route('labor.flow.receive',[$org,$v->id],false),['content_hash'=>$v->content_hash,'confirm'=>true])->assertRedirect();
  $this->assertDatabaseCount('labor_privacy_receipts',1);
  $r=$this->get(route('labor.flow.binding',$org,false))->assertOk()->assertSee('Supervisada simple');$this->export('vinculacion-simple',$r);
  $binding=app(LaborBinding::class);$b=$binding->request($u,$org,['employment_id'=>$period->id,'center_id'=>$center,'browser_label'=>'Teléfono de obra','confirm'=>true]);
  $resident=$this->employee;app(LaborAuthorities::class)->grant($this->responsible,$org,['user_id'=>$resident->id,'capability'=>'binding.manage','parent_id'=>$authorities['binding.manage'],'employer_entity_id'=>$employer->id,'center_id'=>$center,'employee_id'=>$e->id,'expires_at'=>now()->addHours(2)->toIso8601String(),'verified_reference'=>'Residente ficticio verificado']);
  $this->ownIdentity($resident);
  $this->get(route('labor.flow.hub',[],false))->assertOk()->assertSee('Abrir mis tareas laborales');
  $r=$this->get(route('labor.flow.binding.queue',$org,false))->assertOk()->assertSee('Teléfono de obra')->assertDontSee('Configuración avanzada de vinculación');$this->export('residente-autorizacion',$r);
  $this->post(route('labor.flow.binding.decide',[$org,$b['request_id']],false),['decision'=>'approve'])->assertRedirect();
  $this->ownIdentity($u)->withCookie('labor_nonce_'.$org,$b['nonce']);
  $response=$this->post(route('labor.flow.binding.consume',$org,false),['request_id'=>$b['request_id']])->assertRedirect();
  $cookie=collect($response->headers->getCookies())->first(fn($c)=>$c->getName()===LaborBindingController::cookie($org));
  $this->assertNotNull($cookie);$this->assertTrue($cookie->isSecure());$this->assertTrue($cookie->isHttpOnly());$this->assertSame('strict',$cookie->getSameSite());$this->assertSame('/laboral/'.$org,$cookie->getPath());
  $this->ownIdentity($this->responsible);
  $r=$this->get(route('labor.flow.binding.queue',$org,false))->assertOk()->assertSee('Supervisada numérica presencial');$this->export('vinculacion-configuracion',$r);
  $r=$this->get(route('labor.flow.centers',$org,false))->assertOk()->assertSee('Acceso norte');$this->export('centros-puntos',$r);
  $r=$this->get(route('labor.plate',$plate->public_id,false))->assertOk()->assertDontSee($e->display_name);$this->export('placa-qr',$r);
  $qr=$this->get(route('labor.plate.qr',$plate->public_id,false))->assertOk()->assertHeader('Content-Type','image/png');
  if(getenv('FLOW506_EXPORT')==='1')file_put_contents(base_path('docs/asistencia/evidencias/506-ui/placa-qr.png'),$qr->getContent());
  // The original credential is still valid; no session authority is used for marks.
  $this->withCredentials();auth()->logout();$this->withCookie(LaborBindingController::cookie($org),$credential['secret']);
  $r=$this->get(route('labor.flow.mark.show',[$org,$plate->public_id],false))->assertOk()->assertSee('Sin jornada activa');$this->export('checador',$r);
  $d=['context'=>LaborAttendance::context($org,$e->id,$l->id),'command_id'=>(string)Str::uuid(),'employment_id'=>$period->id,'plate'=>$plate->public_id,'plate_assignment_id'=>LaborCenters::publicPlate($plate->public_id)[1]->id,'kind'=>'entry','declared_at'=>now()->toIso8601String()];
  $this->postJson(route('labor.flow.mark',$org,false),$d)->assertOk()->assertJsonPath('result','applied');
  $this->postJson(route('labor.flow.mark',$org,false),$d)->assertOk();$this->assertDatabaseCount('labor_attendance_commands',1);
  $r=$this->get(route('labor.flow.receipt',[$org,$d['command_id']],false))->assertOk()->assertSee('Checado confirmado');$this->export('comprobante-entrada',$r);
  $d['command_id']=(string)Str::uuid();$d['kind']='exit';
  $this->postJson(route('labor.flow.mark',$org,false),$d)->assertOk()->assertJsonPath('result','applied');
  $r=$this->get(route('labor.flow.receipt',[$org,$d['command_id']],false))->assertOk()->assertSee('Salida');$this->export('comprobante-salida',$r);
  $d['command_id']=(string)Str::uuid();
  $this->postJson(route('labor.flow.mark',$org,false),$d)->assertOk()->assertJsonPath('result','pending_review');
  $r=$this->get(route('labor.flow.receipt',[$org,$d['command_id']],false))->assertOk()->assertSee('Pendiente de revisión');$this->export('comprobante-revision',$r);
  $this->get(route('labor.flow.history',$org,false))->assertRedirect(route('login'));
  $this->ownIdentity($u);$r=$this->get(route('labor.flow.history',$org,false))->assertOk()->assertSee('Entrada')->assertSee('Salida');$this->export('historial-checados',$r);
  $this->assertDatabaseCount('labor_attendance_commands',3);
 }
 public function test_origin_csrf_and_feature_boundaries():void {
  extract($this->flowFixtures());$org=$e->organization_id;$this->ownIdentity($u);
  $this->withHeaders(['Origin'=>'https://foreign.example'])->post(route('labor.flow.binding.request',$org,false),[])->assertForbidden();
  $this->withHeaders(['Origin'=>'http://localhost']);
  $this->app['env']='local';
  try{$this->post(route('labor.flow.binding.request',$org,false),[])->assertStatus(419);}finally{$this->app['env']='testing';}
  $this->get(route('labor.flow.privacy.manage',[$org,$employer->id],false))->assertForbidden();
  config(['attendance.marking_enabled'=>false]);
  $this->get(route('labor.flow.mark.show',[$org,$plate->public_id],false))->assertNotFound();
  config(['attendance.centers_enabled'=>false]);
  $queries=[];DB::listen(function($q)use(&$queries){if(str_contains($q->sql,'labor_plates'))$queries[]=$q->sql;});
  $this->get(route('labor.plate',$plate->public_id,false))->assertNotFound();$this->assertSame([],$queries);
  config(['attendance.privacy_enabled'=>false]);
  $this->get(route('labor.flow.notices',$org,false))->assertNotFound();
 }
}

<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLaborDomain;
use Tests\TestCase;
class PersonalPortal503Test extends TestCase
{
 use RefreshDatabase, CreatesLaborDomain;
 protected function setUp(): void {parent::setUp();$this->laborFixtures();}
 public function test_opt_in_home_and_pending_never_disclose_unaccepted_identity(): void
 {
  [$e,$u,$link]=$this->linkPerson();
  $this->ownIdentity($u)->withSession(['employee_organization_id'=>$e->organization_id]);
  $this->get('/mi-espacio')->assertOk()->assertDontSee('Consultar mi expediente');
  config(['attendance.portal_enabled'=>true]);
  $home=$this->get('/mi-espacio')->assertOk()->assertSee('Consultar mi expediente')->assertDontSee($this->employerB->name);
  $r=$this->get('/mi-espacio/expediente')->assertOk()->assertSee('Solicitud de asociación')->assertDontSee($e->display_name)->assertHeader('Cache-Control','no-store, private');
  $this->export('pendiente',$r);$this->export('inicio',$home);
 }
 public function test_revoked_link_does_not_open_identity_or_offer_reactivation(): void
 {
  [$e,$u,$link]=$this->linkPerson();config(['attendance.portal_enabled'=>true]);
  $this->cmd('account.revoke',['revision'=>$link->revision,'close_reason'=>'manager_revoked'],$link->id);
  $this->ownIdentity($u)->withSession(['employee_organization_id'=>$e->organization_id]);
  $r=$this->get('/mi-espacio/expediente')->assertOk()->assertSee('Asociación revocada')->assertDontSee($e->display_name)->assertDontSee('Aceptar asociación de mi expediente');
  $this->export('revocada',$r);
  config(['attendance.portal_enabled'=>false]);
  $this->get('/mi-espacio/expediente')->assertOk()->assertDontSee('Asociación revocada');
 }
 public function test_accepted_history_and_revoked_grant_preserve_boundary(): void
 {
  [$e,$u,$link]=$this->linkPerson();config(['attendance.portal_enabled'=>true]);
  $this->cmd('own.accept',['revision'=>$link->revision,'current_password'=>'IdentityPassword2026'],$link->id,actor:$u);
  $p=$this->patron();$this->periodFor($e,$p);
  DB::table('employee_access_grants')->where('organization_id',$e->organization_id)->where('user_id',$u->id)->update(['status'=>'historical']);
  $this->ownIdentity($u)->withSession(['employee_organization_id'=>$e->organization_id]);
  $r=$this->get('/mi-espacio/expediente')->assertOk()->assertSee('Consulta histórica')->assertSee($e->display_name)->assertSee('Vigente')->assertDontSee($this->employerB->name);
  $this->export('historico',$r);
  DB::table('employee_access_grants')->where('organization_id',$e->organization_id)->where('user_id',$u->id)->update(['status'=>'security_revoked']);
  $this->get('/mi-espacio/expediente')->assertStatus(403)->assertDontSee($e->display_name);
 }
 private function export(string $name,$response): void
 {
  if(getenv('PORTAL503_EXPORT')!=='1')return;
  $dir=base_path('docs/asistencia/evidencias/503-ui');if(!is_dir($dir))mkdir($dir,0777,true);
  $html=preg_replace('/(name="_token" value=")[^"]*/','$1fixture-only',$response->getContent());
  $html=str_replace(['http://localhost','https://localhost'],'',$html);
  file_put_contents($dir.'/'.$name.'.html',$html);
 }
}

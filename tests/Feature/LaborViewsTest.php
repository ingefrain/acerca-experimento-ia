<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesLaborDomain;
use Tests\TestCase;

class LaborViewsTest extends TestCase
{
    use RefreshDatabase, CreatesLaborDomain;
    protected function setUp(): void {parent::setUp();$this->laborFixtures();}
    private function preview(string $name,\Illuminate\Testing\TestResponse $r): void
    {
        if(getenv('LABOR502_EXPORT_UI')!=='1') return;
        $dir=base_path('docs/asistencia/evidencias/'.(getenv('LABOR502_UI_VARIANT')==='identity'?'502-ui-identidad':'502-ui'));if(!is_dir($dir))mkdir($dir,0777,true);
        $html=preg_replace('/(name="_token" value=")[^"]*/','$1fixture-preview-only',$r->getContent());
        $html=preg_replace('/<script\b[^>]*\bdata-presence\b[^>]*>.*?<\/script>/s','',$html);
        $html=str_replace(['http://localhost','https://localhost'],'',$html);
        file_put_contents($dir.'/'.$name.'.html',$html);
    }
    public function test_t502_19_actual_routes_forms_navigation_and_private_mobile_surfaces(): void
    {
        [$e,$u,$link]=$this->linkPerson();$p=$this->patron();$this->periodFor($e,$p);$this->patron('Patronal Alfa Dos');
        $this->ownIdentity($this->responsible)->withSession(['organization_id'=>$this->employerA->id]);
        $this->preview('empleados',$this->get('/admin/labor')->assertOk()->assertSee('Control de asistencia')->assertSee($e->display_name)->assertHeader('Cache-Control','no-store, private'));
        $this->preview('patronales',$this->get('/admin/labor/employers')->assertOk()->assertSee('Patronal Alfa Dos'));
        $this->preview('patronal',$this->get('/admin/labor/employers/'.$p->id)->assertOk()->assertSee('Configuración avanzada'));
        $this->preview('ficha',$this->get('/admin/labor/employees/'.$e->id)->assertOk()->assertSee('Asociación con la cuenta')->assertSee('Vigente')->assertDontSee($this->employerB->name));
        $this->preview('historial',$this->get('/admin/labor/employees/'.$e->id.'/history')->assertOk()->assertSee('Cambios registrados'));
        $this->post('/admin/labor/employers',['context_id'=>$this->employerA->id,'command_id'=>(string)Str::uuid(),'legal_name'=>'Patronal mediante formulario','effective_on'=>'2020-01-01'])->assertRedirect(route('admin.labor.employers'));
        $this->post('/admin/labor/employees',['context_id'=>$this->employerA->id,'command_id'=>(string)Str::uuid(),'display_name'=>'Sin cuenta desde formulario','number_mode'=>'automatic'])->assertRedirect(route('admin.labor.index'));
        $this->post('/admin/labor/employees',['context_id'=>$this->employerB->id,'command_id'=>(string)Str::uuid(),'display_name'=>'Contexto ajeno','number_mode'=>'automatic'])->assertStatus(409);
        $this->assertDatabaseMissing('employees',['display_name'=>'Contexto ajeno']);
        $this->ownIdentity($u)->withSession(['employee_organization_id'=>$e->organization_id]);
        $this->preview('asociacion',$this->get('/mi-espacio/expediente')->assertOk()->assertDontSee($e->display_name));
        $this->get(route('employee.labor.accept',$link->id))->assertStatus(405);
        $this->post(route('employee.labor.accept',$link->id),['context_id'=>$e->organization_id,'command_id'=>(string)Str::uuid(),'revision'=>1,'current_password'=>'IdentityPassword2026'])->assertRedirect(route('employee.labor'));
        $this->preview('personal',$this->get('/mi-espacio/expediente')->assertOk()->assertSee($e->display_name));
    }
    public function test_navigation_denies_unauthorized_users_and_orders_labor_between_agenda_and_loyalty(): void
    {
        $this->ownIdentity($this->responsible)->withSession(['organization_id'=>$this->employerA->id]);
        $r=$this->get('/admin/labor')->assertOk();$dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$r->getContent());$xp=new \DOMXPath($dom);
        $labels=[];foreach($xp->query('//aside//details[@aria-label="Operación"]//a') as $a)$labels[]=trim($a->textContent);
        $this->assertContains('Control de asistencia',$labels);
        // Existing module authorizations may hide adjacent links; source order remains fixed.
        $source=file_get_contents(resource_path('views/admin/partials/navigation.blade.php'));
        $this->assertTrue(strpos($source,'>Agenda<')<strpos($source,'>Control de asistencia<'));
        $this->assertTrue(strpos($source,'>Control de asistencia<')<strpos($source,'>Fidelización<'));
        $this->ownIdentity($this->dual)->withSession(['organization_id'=>$this->employerA->id]);
        $this->get('/admin/account')->assertOk()->assertDontSee('Control de asistencia');
        $this->get('/admin/labor')->assertForbidden();
        config(['attendance.labor_enabled'=>false]);
        $this->ownIdentity($this->responsible)->get('/admin/account')->assertOk()->assertDontSee('Control de asistencia');
    }
    public function test_history_and_mutations_need_their_own_capabilities_and_foreign_ids_are_hidden(): void
    {
        $e=$this->person();$foreign=$this->person(org:$this->employerB->id);
        DB::table('labor_management_permissions')->where('organization_id',$e->organization_id)->whereIn('capability',['employee.edit','history.view'])->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);
        $this->ownIdentity($this->responsible)->withSession(['organization_id'=>$e->organization_id]);
        $this->get('/admin/labor/employees/'.$e->id)->assertOk()->assertDontSee('Guardar ficha');
        $this->get('/admin/labor/employees/'.$e->id.'/history')->assertForbidden();
        $this->get('/admin/labor/employees/'.$foreign->id)->assertNotFound();
        $this->patch('/admin/labor/employees/'.$e->id,['context_id'=>$e->organization_id,'revision'=>1,'command_id'=>(string)Str::uuid(),'display_name'=>'Forbidden edit','status'=>'open'])->assertForbidden();
        $this->assertSame($e->display_name,DB::table('employees')->find($e->id)->display_name);
    }
    public function test_number_form_preserves_selected_mode_and_keeps_validation_visible(): void
    {
        $this->ownIdentity($this->responsible)->withSession(['organization_id'=>$this->employerA->id]);
        $response=$this->get('/admin/labor')->assertOk()->assertSee('labor-form.js')->assertSee('data-labor-number-form',false);
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());$xp=new \DOMXPath($dom);
        $this->assertSame(2,$xp->query('//*[@data-number-field and @hidden]')->length);
        $this->from('/admin/labor')->post('/admin/labor/employees',['context_id'=>$this->employerA->id,'command_id'=>(string)Str::uuid(),'display_name'=>'','number_mode'=>'manual','employee_number'=>'024'])->assertSessionHasErrors('display_name')->assertRedirect('/admin/labor');
        $response=$this->get('/admin/labor')->assertOk()->assertSee('El cambio no se completó')->assertSee('value="024"',false);
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());$xp=new \DOMXPath($dom);
        $this->assertSame(1,$xp->query('//*[@data-number-field="manual" and not(@hidden)]')->length);
        $this->assertSame(1,$xp->query('//*[@data-number-field="reservation" and @hidden]')->length);
        $this->assertSame(1,$xp->query('//input[@name="display_name" and @aria-invalid="true"]')->length);
        $this->assertDatabaseCount('employees',0);
    }
}

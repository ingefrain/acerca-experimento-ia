<?php
namespace Tests\Feature;
use App\Attendance\{LaborNavigation,LaborControl};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\{TestCase};
use Tests\Concerns\CreatesLaborDomain;
class LaborNavigationCompatibilityTest extends TestCase {
 use RefreshDatabase,CreatesLaborDomain;
 public function test_existing_explicit_permissions_keep_their_destination():void {$this->laborFixtures();$this->assertTrue(collect(LaborNavigation::destinations($this->responsible))->contains('org',$this->employerA->id));$this->actingAs($this->responsible)->get('/asistencia?org='.$this->employerA->id)->assertOk()->assertSee('Empleados');}
 public function test_commercial_admin_has_no_implicit_destination():void {$this->laborFixtures();$this->assertSame([],LaborNavigation::destinations($this->dual));$this->actingAs($this->dual)->get('/asistencia')->assertForbidden();}
 public function test_active_organization_selection_requires_membership_and_authority():void {$this->laborFixtures();$this->actingAs($this->responsible)->withHeader('Origin','http://localhost')->post('/asistencia/organizacion',['organization'=>$this->employerA->id])->assertRedirect()->assertSessionHas('organization_id',$this->employerA->id);$this->post('/asistencia/organizacion',['organization'=>99999])->assertForbidden();}
 public function test_revoked_permissions_remove_links():void {$this->laborFixtures();DB::table('labor_management_permissions')->where('manager_user_id',$this->responsible->id)->update(['revoked_at'=>now(),'revoked_by'=>$this->dual->id]);$this->assertSame([],LaborNavigation::destinations($this->responsible));}

 public function test_context_bridge_checks_membership_before_switching():void {$this->laborFixtures();$this->actingAs($this->responsible)->get('/asistencia/'.$this->employerA->id.'/equipo/employees')->assertRedirect(route('admin.labor.employees'))->assertSessionHas('organization_id',$this->employerA->id);$this->get('/asistencia/'.$this->employerB->id.'/equipo/employees')->assertRedirect(route('admin.labor.employees'))->assertSessionHas('organization_id',$this->employerB->id);$this->responsible->organizations()->updateExistingPivot($this->employerB->id,['is_active'=>false]);$this->get('/asistencia/'.$this->employerB->id.'/equipo/employees')->assertForbidden();}
 public function test_privacy_and_notification_routes_are_distinct():void {$routes=app('router')->getRoutes();$this->assertSame('labor.flow.notice',$routes->match(\Illuminate\Http\Request::create('/laboral/1/avisos/1'))->getName());$this->assertSame('labor.push.open',$routes->match(\Illuminate\Http\Request::create('/laboral/1/avisos/notificacion/'.\Illuminate\Support\Str::uuid()))->getName());}
}

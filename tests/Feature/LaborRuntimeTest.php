<?php
namespace Tests\Feature;
use App\Attendance\LaborRuntime;
use Tests\TestCase;
final class LaborRuntimeTest extends TestCase
{
 public function test_demo_needs_exact_identity_and_explicit_switch():void {
  $this->app['env']='production';
  config(['app.url'=>'https://acerca.efra.biz','acerca.site_mode'=>'demo','attendance.demo_enabled'=>false,
   'database.default'=>'pgsql','database.connections.pgsql'=>['driver'=>'pgsql','database'=>'acerca_sandbox','username'=>'acerca_sandbox','port'=>5434]]);
  $this->assertFalse(LaborRuntime::allowed());
  config(['attendance.demo_enabled'=>true]);$this->assertTrue(LaborRuntime::allowed());
  foreach(['app.url'=>'https://acerca.mx','database.connections.pgsql.database'=>'acerca_prod','database.connections.pgsql.username'=>'acerca_prod','database.connections.pgsql.port'=>5433,'database.connections.pgsql.url'=>'pgsql://other'] as $key=>$value){
   $old=config($key);config([$key=>$value]);$this->assertFalse(LaborRuntime::allowed());config([$key=>$old]);
  }
  $this->app['env']='testing';
 }
 public function test_production_is_rejected_even_in_local_environment():void {
  config(['app.url'=>'https://acerca.mx','attendance.demo_enabled'=>true]);$this->assertFalse(LaborRuntime::allowed());
  config(['app.url'=>'http://localhost','database.connections.'.config('database.default').'.database'=>'acerca_prod']);$this->assertFalse(LaborRuntime::allowed());
 }
}

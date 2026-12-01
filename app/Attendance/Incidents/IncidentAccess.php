<?php
namespace App\Attendance\Incidents;
use App\Attendance\LaborControl;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class IncidentAccess {
 public const CAPS=['incidents.view','adjustments.propose','adjustments.resolve','attendance.state.correct'];
 public static function own(User $u,int $org,object $p):bool {
  try{[,,,$e]=LaborControl::own($u,$org,false,false);return (int)$e->id===(int)$p->employee_id;}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){return false;}
 }
 public static function allows(User $u,int $org,string $cap,object $p,?int $center=null):bool {
  if(!config('attendance.incidents_enabled',false))return false;
  if(in_array($cap,['incidents.view','adjustments.propose'],true)&&self::own($u,$org,$p))return true;
  // Resolution and state repair always require complete employment scope, never a center delegation.
  return LaborControl::authority($u,$org,$cap,$p->employer_entity_id,in_array($cap,['incidents.view','adjustments.propose'])?$center:null,$p->employee_id,employment:$p->id)!==null;
 }
 public static function require(User $u,int $org,string $cap,object $p,?int $center=null):void {
  LaborControl::enabled($org,'incidents_enabled');abort_unless(self::allows($u,$org,$cap,$p,$center),403,'Falta la facultad expresa para este caso.');
  if(in_array($cap,['adjustments.resolve','attendance.state.correct']))abort_if(DB::table('employee_account_links')->where('organization_id',$org)->where('employee_id',$p->employee_id)->where('user_id',$u->id)->exists(),403,'No puedes resolver ni corregir tu propia relación laboral. El caso queda pendiente para otro responsable autorizado.');
 }
 public static function full(User $u,int $org,object $p):bool {return self::own($u,$org,$p)||LaborControl::authority($u,$org,'incidents.view',$p->employer_entity_id,null,$p->employee_id,employment:$p->id)!==null;}
}

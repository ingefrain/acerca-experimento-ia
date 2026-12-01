<?php
namespace App\Attendance\Schedules;
use App\Attendance\LaborControl;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class ScheduleAccess {
 public const CAPS=['schedules.view','schedules.manage','schedules.assign','schedules.policy'];
 public static function allows(User $u,int $org,string $cap,?object $period=null):bool {
  if(!config('attendance.schedules_enabled',false))return false;
  return LaborControl::authority($u,$org,$cap,$period?->employer_entity_id,null,$period?->employee_id,employment:$period?->id)!==null;
 }
 public static function require(User $u,int $org,string $cap,?object $period=null):void {
  LaborControl::enabled($org,'schedules_enabled');LaborControl::actor($u,true);abort_unless(self::allows($u,$org,$cap,$period),403,'Se requiere una facultad expresa de horarios para esta relación laboral.');
 }
 public static function periods(User $u,int $org,string $cap='schedules.view') {
  LaborControl::enabled($org,'schedules_enabled');
  return DB::table('employments')->where('organization_id',$org)->where('status','confirmed')->orderBy('id')->get()->filter(fn($p)=>self::allows($u,$org,$cap,$p));
 }
}

<?php
namespace App\Attendance\Journeys;
use App\Attendance\LaborControl;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class JourneyAccess {
 public const CAPS=['journeys.view','journeys.calculate'];
 public static function allows(User $u,int $org,string $cap,object $p):bool {
  if(!config('attendance.journeys_enabled',false))return false;
  // No center is passed: a center-scoped resident cannot see a cross-site episode.
  return LaborControl::authority($u,$org,$cap,$p->employer_entity_id,null,$p->employee_id,employment:$p->id)!==null;
 }
 public static function require(User $u,int $org,string $cap,object $p):void {
  LaborControl::enabled($org,'journeys_enabled');abort_unless(self::allows($u,$org,$cap,$p),403,'Se requiere una facultad expresa para la relación completa.');
 }
 public static function periods(User $u,int $org,string $cap='journeys.view') {
  LaborControl::enabled($org,'journeys_enabled');return DB::table('employments')->where('organization_id',$org)->orderByDesc('starts_on')->get()->filter(fn($p)=>self::allows($u,$org,$cap,$p));
 }
}

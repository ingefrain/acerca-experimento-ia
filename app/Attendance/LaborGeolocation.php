<?php
namespace App\Attendance;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB,Validator};
/** Versioned point-in-time evidence. Coordinates are declarations, not proof of presence. */
final class LaborGeolocation {
 public const CAPS=['geo.policy','geo.configure'];
 public static function policy(int $org):?object {return DB::table('labor_geo_policies')->where('organization_id',$org)->orderByDesc('id')->first();}
 public static function circle(int $org,int $center,int $point):?object {
  $q=DB::table('labor_geo_circles')->where('organization_id',$org)->where('center_id',$center);
  return (clone $q)->where('point_id',$point)->orderByDesc('id')->first()??$q->whereNull('point_id')->orderByDesc('id')->first();
 }
 public function configure(User $user,int $org,array $input):int {
  LaborControl::enabled($org,'geolocation_enabled');
  $d=Validator::make($input,['mode'=>'required|in:off,required','min_radius'=>'required|integer|between:5,5000','max_radius'=>'required|integer|between:5,5000|gte:min_radius','max_accuracy'=>'required|integer|between:5,1000','max_age'=>'required|integer|between:5,300','timeout_seconds'=>'required|integer|between:3,30'])->validate();
  return DB::transaction(function()use($user,$org,$d){
   LaborControl::require($user,$org,'geo.policy');DB::table('organizations')->where('id',$org)->lockForUpdate()->first();
   $id=DB::table('labor_geo_policies')->insertGetId($d+['organization_id'=>$org,'actor_user_id'=>$user->id,'created_at'=>now()]);LaborControl::audit($org,$user->id,'geo.policy',$id);return $id;
  },3);
 }
 public function fence(User $user,int $org,array $input):int {
  LaborControl::enabled($org,'geolocation_enabled');
  $d=Validator::make($input,['policy_id'=>'required|integer','center_id'=>'required|integer','point_id'=>'nullable|integer','latitude'=>'required|numeric|between:-90,90','longitude'=>'required|numeric|between:-180,180','radius'=>'required|integer|between:5,5000'])->validate();
  return DB::transaction(function()use($user,$org,$d){
   $c=LaborControl::row('labor_centers',$org,(int)$d['center_id'],false);LaborControl::require($user,$org,'geo.configure',$c->employer_entity_id,$c->id);
   DB::table('organizations')->where('id',$org)->lockForUpdate()->first();$c=LaborControl::row('labor_centers',$org,$c->id);abort_unless($c->status==='active',409);
   if(!empty($d['point_id'])){$p=LaborControl::row('labor_points',$org,(int)$d['point_id']);abort_unless($p->center_id===$c->id&&$p->status==='active',403);}
   $policy=self::policy($org);abort_unless($policy,422,'El administrador debe configurar los límites primero.');
   abort_unless((int)$d['policy_id']===$policy->id,409,'La política cambió. Actualiza los límites antes de guardar.');
   abort_unless($d['radius']>=$policy->min_radius&&$d['radius']<=$policy->max_radius,422,'Radio fuera de los límites autorizados.');
   $id=DB::table('labor_geo_circles')->insertGetId($d+['organization_id'=>$org,'employer_entity_id'=>$c->employer_entity_id,'policy_id'=>$policy->id,'actor_user_id'=>$user->id,'created_at'=>now()]);LaborControl::audit($org,$user->id,'geo.circle',$id);return $id;
  },3);
 }
 /** Signed acquisition context binds organization, employment, plate assignment and versions. No coordinates. */
 public static function context(int $org,int $employment,int $assignment,int $center,int $point):?array {
  if(!config('attendance.geolocation_enabled',false))return null;
  $p=self::policy($org);if(!$p||$p->mode==='off')return null;$f=self::circle($org,$center,$point);
  $body=implode(':',[$org,$employment,$assignment,$p->id,$f?->id??0,now()->timestamp]);
  return ['token'=>base64_encode($body).'.'.hash_hmac('sha256',$body,(string)config('app.key')),'timeout'=>$p->timeout_seconds,'max_age'=>$p->max_age,'max_accuracy'=>$p->max_accuracy,'fence'=>$f?['latitude'=>(float)$f->latitude,'longitude'=>(float)$f->longitude,'radius'=>(int)$f->radius,'valid'=>$f->radius>=$p->min_radius&&$f->radius<=$p->max_radius]:null];
 }
 public static function normalize(array $input):array {
  return Validator::make($input,['status'=>'required|in:ok,denied,timeout,unavailable','token'=>'nullable|string|max:300','latitude'=>'nullable|numeric|between:-90,90','longitude'=>'nullable|numeric|between:-180,180','accuracy'=>'nullable|numeric|between:0,100000','acquired_at'=>'nullable|date'])->validate();
 }
 public static function distance(float $lat,float $lon,float $a,float $b):float {
  $x=sin(deg2rad($a-$lat)/2)**2+cos(deg2rad($lat))*cos(deg2rad($a))*sin(deg2rad($b-$lon)/2)**2;
  return 6371008.8*2*asin(sqrt(max(0,min(1,$x))));
 }
 /** Called within the marking transaction, after authorization and idempotent recovery. */
 public static function evaluate(int $org,object $period,object $assignment,?array $sample,CarbonImmutable $received):?array {
  if(!config('attendance.geolocation_enabled',false))return null;
  DB::table('organizations')->where('id',$org)->sharedLock()->first();
  $p=self::policy($org);if(!$p||$p->mode==='off')return null;
  $f=self::circle($org,$assignment->center_id,$assignment->point_id);$reason='missing_location';$distance=null;
  $geo=['policy_id'=>$p->id,'circle_id'=>$f?->id,'received_at'=>$received,'latitude'=>$sample['latitude']??null,'longitude'=>$sample['longitude']??null,'accuracy'=>$sample['accuracy']??null,'acquired_at'=>isset($sample['acquired_at'])?CarbonImmutable::parse($sample['acquired_at'])->utc():null];
  $parts=explode('.',$sample['token']??'');$body=base64_decode($parts[0]??'',true);$valid=$body!==false&&count($parts)===2&&hash_equals(hash_hmac('sha256',$body,(string)config('app.key')),$parts[1]);$v=$valid?explode(':',$body):[];
  $bound=$valid&&count($v)===6&&(int)$v[0]===$org&&(int)$v[1]===$period->id&&(int)$v[2]===$assignment->id&&(int)$v[3]===$p->id&&(int)$v[4]===($f?->id??0)&&(int)$v[5]<=$received->timestamp+5&&(int)$v[5]>=$received->timestamp-300;
  $evaluation='indeterminate';
  if(!$bound)$reason='changed_or_expired_context';
  elseif(!$f)$reason='missing_fence';
  elseif($f->radius<$p->min_radius||$f->radius>$p->max_radius)$reason='fence_requires_review';
  elseif(($sample['status']??'')!=='ok')$reason='location_'.($sample['status']??'unavailable');
  elseif($geo['latitude']===null||$geo['longitude']===null||$geo['accuracy']===null||!$geo['acquired_at'])$reason='incomplete_location';
  elseif($geo['accuracy']>$p->max_accuracy)$reason='low_accuracy';
  elseif($geo['acquired_at']->timestamp>$received->timestamp+5||$geo['acquired_at']->timestamp<$received->timestamp-$p->max_age)$reason='stale_location';
  else {
   $distance=self::distance((float)$f->latitude,(float)$f->longitude,(float)$geo['latitude'],(float)$geo['longitude']);
   $evaluation=$distance+$geo['accuracy']<=$f->radius?'interior':($distance-$geo['accuracy']>$f->radius?'exterior':'indeterminate');$reason=$evaluation==='indeterminate'?'accuracy_overlaps_boundary':'distance_evaluated';
  }
  return $geo+['distance'=>$distance,'evaluation'=>$evaluation,'reason'=>$reason];
 }
}

<?php
namespace App\Attendance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
final class AuthorityExpiry {
 public static function resolve(int $org,array $data):?string {
  if(($data["expiry_mode"]??null)==="indefinite")return null;
  // Legacy callers and already stored instants keep their original interpretation.
  if(!isset($data['expiry_mode']))return Validator::make($data,['expires_at'=>'required|date|after:now'])->validate()['expires_at'];
  $d=Validator::make($data,['expiry_mode'=>'required|in:day,exact','expiry_timezone'=>'required|timezone','last_valid_day'=>'required_if:expiry_mode,day|nullable|date_format:Y-m-d','exact_expiry'=>'required_if:expiry_mode,exact|nullable|date_format:Y-m-d\TH:i'])->validate();
  LaborTimezones::validateSelection($org,$d['expiry_timezone']);
  $at=$d['expiry_mode']==='day'?CarbonImmutable::createFromFormat('!Y-m-d',$d['last_valid_day'],$d['expiry_timezone'])->addDay()->startOfDay():CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$d['exact_expiry'],$d['expiry_timezone']);
  $field=$d['expiry_mode']==='day'?'last_valid_day':'exact_expiry';
  if($d['expiry_mode']==='exact'&&$at->format('Y-m-d\TH:i')!==$d['exact_expiry'])throw ValidationException::withMessages([$field=>'La hora no existe en esta zona por el cambio de horario.']);
  if($at->lte(now()))throw ValidationException::withMessages([$field=>'La vigencia debe terminar en el futuro.']);
  return $at->utc()->toIso8601String();
 }
}

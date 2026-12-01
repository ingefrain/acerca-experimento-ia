@php($formId='labor-'.\Illuminate\Support\Str::random(8))
@php($numberChoice=$numberChoice??false)
@php($selectedNumberMode=$numberChoice?old('number_mode','automatic'):'automatic')
<form @if($async??false) data-admin-async data-idempotent="true" @endif class="labor-form" method="POST" action="{{ $action }}" @if($numberChoice) data-labor-number-form @endif>
@csrf
@if(($method ?? 'POST') !== 'POST') @method($method) @endif
<input type="hidden" name="context_id" value="{{ $organization->id ?? $grant->organization_id }}">
<input type="hidden" name="command_id" value="{{ \Illuminate\Support\Str::uuid() }}">
@foreach(($hidden ?? []) as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
@foreach($fields as $key=>$field)
@php($numberField=$numberChoice?(['employee_number'=>'manual','identifier_id'=>'reservation'][$key]??null):null)
@php($fieldValue=$numberChoice?old($key,$key==='number_mode'?'automatic':old($key,$field[2]??'')):old($key,$field[2]??''))
<div @if($numberField) id="{{ $formId.'-'.$numberField }}" data-number-field="{{ $numberField }}" @if($selectedNumberMode!==$numberField) hidden @endif @endif>
<label for="{{ $formId.'-'.$key }}">{{ $field[0] }}@if(!($field[3]??false)) <span aria-hidden="true">*</span>@endif</label>
@if($key==='calendar_timezone')<select id="{{ $formId.'-'.$key }}" name="{{ $key }}" required>@foreach(\App\Attendance\LaborTimezones::options($fieldValue?:'America/Mexico_City') as $zone=>$label)<option value="{{ $zone }}" @selected(($fieldValue?:'America/Mexico_City')===$zone)>{{ $label }}</option>@endforeach</select>
@elseif(is_array($field[1]))
<select id="{{ $formId.'-'.$key }}" name="{{ $key }}" @required(!($field[3]??false)) @if($numberChoice && $key==='number_mode') aria-controls="{{ $formId.'-manual '.$formId.'-reservation' }}" aria-describedby="{{ $formId.'-number-help' }}" @endif @if($numberChoice && $errors->has($key)) aria-invalid="true" @endif>
@foreach($field[1] as $value=>$label)<option value="{{ $value }}" @selected((string)$fieldValue===(string)$value)>{{ $label }}</option>@endforeach
</select>
@else
<input id="{{ $formId.'-'.$key }}" name="{{ $key }}" type="{{ $field[1] }}" value="{{ $field[1]==='password'?'':$fieldValue }}" @required(!($field[3]??false)) @if($field[1]==='text') maxlength="{{ $key==='display_name'?160:($key==='legal_name'?200:240) }}" @endif @if($field[1]==='password') autocomplete="current-password" @endif @if($numberChoice && $errors->has($key)) aria-invalid="true" @endif>
@endif
</div>
@endforeach
@if($numberChoice)
<p id="{{ $formId.'-number-help' }}" class="labor-hint">El número se genera automáticamente. Elige otra opción sólo para conservar un número existente o usar una reserva. Los números de otras personas no se reutilizan.</p>
<noscript><style>[data-labor-number-form] [data-number-field][hidden]{display:block!important}</style><p>Sin JavaScript se muestran ambas alternativas; completa únicamente la correspondiente al tipo de número elegido.</p></noscript>
@endif
@if(!empty($scheduleChoice))<label for="{{ $formId }}-schedule">Horario existente (opcional)</label><select id="{{ $formId }}-schedule" name="schedule_version_id"><option value="">Sin asignar por ahora</option>@foreach($scheduleChoice as $id=>$label)<option value="{{ $id }}" @selected((string)old('schedule_version_id',$scheduleDefault??'')===(string)$id) @if(isset($scheduleCatalog[$id])) data-timezone="{{ $scheduleCatalog[$id]->calendar_timezone }}" @endif>{{ $label }}</option>@endforeach</select><p>Se aplicará desde mañana o desde el inicio de la relación, si es posterior. Puedes completar la incorporación sin horario.</p>@endif
<div class="form-actions">@if($async??false)<button type="button" class="btn btn-secondary" data-dialog-close>Cancelar</button>@endif<button type="submit" class="btn">{{ $submit }}</button></div>
</form>

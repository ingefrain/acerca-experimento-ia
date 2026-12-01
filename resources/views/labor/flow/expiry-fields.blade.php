<fieldset data-authority-expiry><legend>Vigencia</legend>
<label>Último día de vigencia<input type="date" name="last_valid_day" required value="{{ old('last_valid_day') }}" data-expiry-day></label>
<p>Vence al comenzar el día siguiente, a las 00:00 en la zona indicada. No modifica permisos existentes.</p>
<details><summary>Configuración avanzada de vigencia</summary>
<label>Zona horaria aplicable<select name="expiry_timezone">@foreach(\App\Attendance\LaborTimezones::options() as $zone=>$label)<option value="{{ $zone }}" @selected($zone===old('expiry_timezone','America/Mexico_City'))>{{ $label }}</option>@endforeach</select></label>
<label>Precisión<select name="expiry_mode" data-expiry-mode><option value="day">Último día completo</option><option value="exact">Instante exacto</option></select></label>
<label hidden data-expiry-exact-label>Fecha y hora exactas<input type="datetime-local" name="exact_expiry" data-expiry-exact disabled></label></details>
<p data-expiry-zone-note>Zona: Ciudad de México (centro). Puedes cambiarla en configuración avanzada.</p></fieldset>

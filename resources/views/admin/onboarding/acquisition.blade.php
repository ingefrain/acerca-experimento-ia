@if(auth()->user()->isCommercialExecutive())
<p class="muted">Captación atribuida a ti</p>
@else
<label for="acquired-by">Captación comercial</label>
<select id="acquired-by" name="acquired_by" @fieldAttributes('acquired_by', true)>
<option value="">Captación directa</option>
@foreach($sellers as $seller)<option value="{{ $seller->id }}" @selected((string)$formState->old('acquired_by', $acquisitionDefault ?? null) === (string)$seller->id)>{{ $seller->name }}</option>@endforeach
</select>@fieldError('acquired_by')
@endif

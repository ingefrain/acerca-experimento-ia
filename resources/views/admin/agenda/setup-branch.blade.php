@if(count($branchOptions) === 1)
<div class="agenda-control-field">
    <span class="agenda-control-label">{{ $branchLabel }}</span>
    <span class="agenda-readonly-value">{{ array_values($branchOptions)[0] }}</span>
    <input type="hidden" name="branch_id" value="{{ array_key_first($branchOptions) }}">
</div>
@else
<label class="agenda-control-field">{{ $branchLabel }}
    <select name="branch_id">
        @foreach($branchOptions as $value => $label)<option value="{{ $value }}" @selected((string) $branchValue === (string) $value)>{{ $label }}</option>@endforeach
    </select>
</label>
@endif

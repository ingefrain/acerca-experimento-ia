@switch($a->scope_kind)
@case('organization')Toda la empresa @break
@case('employer'){{ $employers->firstWhere('id',$a->employer_entity_id)?->label ?? 'Entidad patronal autorizada' }} @break
@case('center'){{ $centers->firstWhere('id',$a->center_id)?->name ?? 'Obra autorizada' }} @break
@case('employee'){{ $employees->firstWhere('id',$a->employee_id)?->display_name ?? 'Expediente autorizado' }} @break
@case('employment')Relación de {{ $employees->firstWhere('id',$a->employee_id)?->display_name ?? 'trabajador autorizado' }} @break
@endswitch

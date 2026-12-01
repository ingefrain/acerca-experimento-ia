@props(['status'])
<span class="badge charge-{{ $status }}">{{ ['pending'=>'Pendiente','partial'=>'Parcial','overdue'=>'Vencido','paid'=>'Pagado','waived'=>'Condonado','adjusted'=>'Liquidado con ajuste','cancelled'=>'Cancelado'][$status] ?? 'Pendiente' }}</span>

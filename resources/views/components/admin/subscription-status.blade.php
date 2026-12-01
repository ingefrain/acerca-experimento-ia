@props(['status'])
<span class="badge subscription-{{ $status }}">{{ ['active'=>'Activa','trial'=>'Prueba','past_due'=>'Pago vencido','expired'=>'Vencida','suspended'=>'Suspendida','cancelled'=>'Cancelada','missing'=>'Sin plan','scheduled'=>'Por iniciar'][$status] ?? $status }}</span>

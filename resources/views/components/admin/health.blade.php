@props(['status'])
<span class="badge health-{{ $status }}">{{ ['setup'=>'En configuración','healthy'=>'Listo','attention'=>'Requiere atención','inactive'=>'Sin actividad','expired'=>'Vencido / terminado','suspended'=>'Suspendido'][$status] }}</span>

@props(['status'])
<span class="badge badge-appointment-{{ $status }}">{{ \App\Models\Appointment::STATUSES[$status] ?? $status }}</span>

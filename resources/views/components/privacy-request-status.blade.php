@props(['status'])
<span class="badge">{{ \App\Models\PrivacyRequest::STATUSES[$status] ?? $status }}</span>

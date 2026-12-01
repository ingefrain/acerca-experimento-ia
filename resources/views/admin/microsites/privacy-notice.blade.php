@if($productPrivacyMissing)
<x-admin.alert variant="warning">Configura tu aviso de privacidad para comenzar a recibir solicitudes de información desde tus fichas de producto.
@if($canConfigurePrivacy)<a href="{{ route('admin.organization-privacy.index', $privacyOrganization) }}">Configurar privacidad</a>@endif
</x-admin.alert>
@endif

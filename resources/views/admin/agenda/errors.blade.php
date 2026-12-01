@if($errors->any())
    <x-admin.alert variant="error"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></x-admin.alert>
@endif

@extends('layouts.public')
@php
    $seoTitle = $microsite->title.' | '.$microsite->organization->name;
    $seoDescription = $microsite->description ?: 'Solicita información sobre este producto.';
    $seoImage = ($microsite->photos[0] ?? $microsite->cover_path) ? asset('storage/'.($microsite->photos[0] ?? $microsite->cover_path)) : asset('assets/brand/logo-acerca-opengraph.jpg');
    $primary = preg_match('/^#[0-9a-fA-F]{6}$/', $microsite->primary_color ?? '') ? $microsite->primary_color : '#7A3CFF';
@endphp
@section('styles')<link rel="stylesheet" href="{{ asset('assets/microsites/product.css') }}"><style>:root{--product-color:{{ $primary }}}</style>@endsection
@section('content')
<main class="product-page">
    <header><p class="product-business">{{ $microsite->organization->name }}</p><h1>{{ $microsite->title }}</h1></header>
    @php($pictures = $microsite->photos ?: ($microsite->cover_path ? [$microsite->cover_path] : []))
    @if($pictures)<div class="product-photos" aria-label="Fotografías del producto">@foreach($pictures as $path)<a href="{{ asset('storage/'.$path) }}" target="_blank" rel="noopener" aria-label="Ampliar fotografía de {{ $microsite->title }}"><img src="{{ asset('storage/'.$path) }}" alt="{{ $microsite->title }} · fotografía {{ $loop->iteration }}" @if(!$loop->first) loading="lazy" @endif></a>@endforeach</div>@endif
    @if($microsite->description)<p class="product-text">{{ $microsite->description }}</p>@endif
    <dl class="product-specs">@foreach(['creator_name'=>'Autor o fabricante', 'materials'=>'Técnica o materiales', 'dimensions'=>'Dimensiones'] as $field=>$label)@if($microsite->$field)<div><dt>{{ $label }}</dt><dd>{{ $microsite->$field }}</dd></div>@endif @endforeach</dl>
    @if($microsite->additional_information)<section><h2>Información adicional</h2><p class="product-text">{{ $microsite->additional_information }}</p></section>@endif
    @if($canContact)
    <section class="product-contact" id="consulta"><h2>Solicitar información</h2>
    @if(session('lead_success'))<p role="status">{{ session('lead_success') }}</p>@endif
    @if($errors->any())<div role="alert"><p>Revisa tu solicitud:</p><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('microsites.contact', $microsite->slug) }}">
        @formStart('product-lead-'.$microsite->id)
        @csrf<input type="hidden" name="submission_token" value="{{ $submissionToken }}">
        <label for="name">Nombre *</label><input id="name" name="name" autocomplete="name" required maxlength="120" value="{{ $formState->old('name') }}" @fieldAttributes('name', true)>@fieldError('name')
        <p>Proporciona al menos un medio de contacto.</p>
        <label for="phone">Teléfono</label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="30" value="{{ $formState->old('phone') }}" @fieldAttributes('phone', true)>@fieldError('phone')
        <label for="email">Correo electrónico</label><input id="email" name="email" type="email" autocomplete="email" maxlength="160" value="{{ $formState->old('email') }}" @fieldAttributes('email', true)>@fieldError('email')
        <label for="message">Mensaje (opcional)</label><textarea id="message" name="message" rows="3" maxlength="2000" @fieldAttributes('message', true)>{{ $formState->old('message') }}</textarea>@fieldError('message')
        <div class="product-honeypot" aria-hidden="true"><label for="company_website">Dejar vacío</label><input id="company_website" name="company_website" tabindex="-1" autocomplete="off"></div>
        <button type="submit">Enviar solicitud</button>
        <p class="product-privacy">Al enviar este formulario, aceptas el tratamiento de tus datos personales para atender tu solicitud, conforme al <a href="{{ $privacyNotice->publicUrl() }}" target="_blank" rel="noopener noreferrer">aviso de privacidad</a> del negocio.</p>
    </form></section>
    @else
    <p class="product-privacy" role="status">El formulario de solicitud de información no está disponible temporalmente.</p>
    @endif
    <footer>Una experiencia de <a href="{{ route('landing') }}">ACERCA</a></footer>
</main>
@endsection

<div class="contact-card card-soft" id="contact-form">
    <div class="contact-intro"><p class="eyebrow text-gradient-brand">Contacto</p><h3>Cuéntanos sobre tu negocio</h3><p>Déjanos tus datos y te contactaremos para conocer lo que necesitas.</p></div>
    @if(session('contact_success'))<div class="contact-success" role="status">{{ session('contact_success') }}</div>@endif
    @if($errors->any())<div class="contact-error-summary" role="alert">Revisa los campos marcados para enviar tu solicitud.</div>@endif
    <form action="{{ route('contact.store') }}" method="POST">
@formStart(hash('sha256', (route('contact.store')).'|resources/views/partials/contact-form.blade.php:0'))
<p class="form-required-note">* Campos obligatorios. Los demás son opcionales.</p>
@csrf
        <div class="contact-fields">
            <div class="contact-field"><label for="lead-name">Nombre <span aria-hidden="true">*</span></label><input id="lead-name" name="name" type="text" value="{{ $formState->old('name') }}" autocomplete="name" required maxlength="120"  @fieldAttributes('name', true, 'lead-name')>@fieldError('name')</div>
            <div class="contact-field"><label for="lead-business">Negocio</label><input id="lead-business" name="business_name" type="text" value="{{ $formState->old('business_name') }}" autocomplete="organization" maxlength="160"  @fieldAttributes('business_name', true, 'lead-business')>@fieldError('business_name')</div>
            <div class="contact-field"><label for="lead-phone">WhatsApp / teléfono <span aria-hidden="true">*</span></label><input id="lead-phone" name="phone" value="{{ $formState->old('phone') }}" autocomplete="tel" required maxlength="30"  type="tel" @fieldAttributes('phone', true, 'lead-phone')>@fieldError('phone')</div>
            <div class="contact-field"><label for="lead-email">Correo electrónico</label><input id="lead-email" name="email" type="email" value="{{ $formState->old('email') }}" autocomplete="email" maxlength="160"  @fieldAttributes('email', true, 'lead-email')>@fieldError('email')</div>
            <div class="contact-field"><label for="lead-city">Ciudad</label><input id="lead-city" name="city" type="text" value="{{ $formState->old('city') }}" autocomplete="address-level2" maxlength="120"  @fieldAttributes('city', true, 'lead-city')>@fieldError('city')</div>
            <div class="contact-field"><label for="lead-service">Servicio de interés</label><select id="lead-service" name="interested_service"  @fieldAttributes('interested_service', true, 'lead-service')><option value="" @selected($formState->hasOld('interested_service') ? (string) $formState->old('interested_service') === (string) ('') : (false))>Selecciona una opción</option>@foreach(\App\Models\Lead::SERVICES as $value => $label)<option value="{{ $value }}"  @selected($formState->hasOld('interested_service') ? (string) $formState->old('interested_service') === (string) (($value)) : (request()->query('service') === $value))>{{ $label }}</option>@endforeach</select>@fieldError('interested_service')</div>
            <div class="contact-field full"><label for="lead-message">Mensaje</label><textarea id="lead-message" name="message" rows="4" maxlength="2000"  @fieldAttributes('message', true, 'lead-message')>{{ $formState->old('message') }}</textarea>@fieldError('message')</div>
        </div>
        <div class="contact-honeypot" aria-hidden="true"><label for="company-website">Sitio web de la empresa (dejar vacío)</label><input id="company-website" name="company_website" type="text" tabindex="-1" autocomplete="off" value="{{ $formState->old('company_website') }}" @fieldAttributes('company_website', true)>@fieldError('company_website')</div>
        <div class="contact-consent"><input id="lead-consent" name="consent" type="checkbox" value="1" required @checked($formState->old('consent'))  @fieldAttributes('consent', true, 'lead-consent')>@fieldError('consent')<div><label for="lead-consent">He leído y acepto el uso de mis datos para que ACERCA pueda contactarme. <span aria-hidden="true">*</span></label></div></div>
        <button class="btn-brand contact-submit" type="submit">Enviar solicitud <x-landing.icon name="arrow" /></button>
    <x-privacy-notice  />
</form>
</div>

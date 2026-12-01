<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Notifications\{AccountActivationInvitation, AccountPasswordReset, AppointmentCreated, LeadCreatedForBusiness};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

class NotificationSpanishTest extends TestCase
{
    use RefreshDatabase, \Illuminate\Support\Traits\Localizable;

    public function test_shared_template_is_spanish_with_dynamic_actions_and_unchanged_links(): void
    {
        app()->setLocale('en'); // Workers must not depend on the environment's default locale.
        $organization = \App\Models\Organization::create(['name'=>'Negocio ficticio', 'slug'=>'spanish-mail', 'is_active'=>true]);
        $lead = Lead::create(['organization_id'=>$organization->id, 'name' => 'Visitante ficticio', 'email' => 'visitor@example.test', 'status' => 'new', 'source' => 'product', 'resource_name' => 'Horizontes']);
        $user = User::factory()->make(['email' => 'account@example.test']);
        $cases = [
            [new LeadCreatedForBusiness($lead->id, $organization->id), new AnonymousNotifiable, 'Ver solicitud'],
            [new AccountActivationInvitation('https://example.test/activate/test-token', 'Negocio ficticio'), $user, 'Activar mi cuenta'],
            [new AccountPasswordReset('test-reset-token'), $user, 'Restablecer contraseña'],
            [new AppointmentCreated(['business'=>'Negocio', 'service'=>'Servicio', 'staff'=>'Profesional', 'when'=>'10:00', 'confirmation_url'=>'https://example.test/confirm/test-token']), $user, 'Confirmar mi cita'],
        ];
        foreach ($cases as [$notification, $recipient, $action]) {
            $this->assertSame('es', $notification->locale);
            $message = $notification->toMail($recipient);
            $html = $this->withLocale($notification->locale, fn () => (string) $message->render());
            $this->assertStringContainsString('Si tienes problemas para hacer clic en el botón “'.$action.'”', $html);
            $this->assertStringContainsString('Todos los derechos reservados.', $html);
            $this->assertStringContainsString(e($message->actionUrl), $html);
            $this->assertStringNotContainsString('having trouble clicking', $html);
            $this->assertStringNotContainsString('All rights reserved', $html);
            $this->assertSame('en', app()->getLocale());
        }
        $default = $this->withLocale('es', fn () => (string) (new MailMessage)->line('Aviso')->render());
        $this->assertStringContainsString('¡Hola!', $default);
        $this->assertStringContainsString('Saludos,', $default);
        $error = $this->withLocale('es', fn () => (string) (new MailMessage)->error()->line('Aviso')->render());
        $this->assertStringContainsString('¡Vaya!', $error);
    }
}

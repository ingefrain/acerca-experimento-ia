<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Organization;
use App\Notifications\AppointmentCreated;
use App\Services\AppointmentBookingService;
use App\Services\AppointmentCustomerConfirmation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesAgenda;
use Tests\TestCase;

class AgendaCustomerConfirmationTest extends TestCase
{
    use CreatesAgenda, RefreshDatabase;

    private function requireConfirmation(): void
    {
        config(['notifications.email_enabled' => true]);
        $this->organization->forceFill(['requires_customer_confirmation' => true])->save();
    }

    private function book(array $overrides = []): Appointment
    {
        return app(AppointmentBookingService::class)->book($this->organization->id, $this->bookingData($overrides));
    }

    private function verificationUrl(Appointment $appointment): string
    {
        return app(AppointmentCustomerConfirmation::class)->url($appointment, $appointment->customerConfirmationToken);
    }

    public function test_required_email_is_validated_in_review_final_post_and_booking_service(): void
    {
        $this->requireConfirmation();
        foreach (['booking.review', 'booking.store'] as $route) {
            $this->post(route($route, $this->organization->slug), $this->bookingData(['customer_email' => null]))
                ->assertSessionHasErrors('customer_email');
        }
        $this->assertValidation('customer_email', fn () => $this->book(['customer_email' => null]));
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_email_has_purpose_specific_link_and_clicks_are_idempotent_without_changing_status(): void
    {
        $this->requireConfirmation();
        Notification::fake();
        $appointment = $this->book();
        $url = $this->verificationUrl($appointment);
        $this->assertTrue($appointment->requires_customer_confirmation);
        $this->assertNull($appointment->customer_confirmed_at);
        $this->assertSame(64, strlen($appointment->customerConfirmationToken));
        $this->assertNotSame($appointment->public_reference, $appointment->customerConfirmationToken);
        $this->assertSame(hash('sha256', $appointment->customerConfirmationToken), $appointment->confirmation_token_hash);
        Notification::assertSentOnDemand(AppointmentCreated::class, function ($notification, $channels, $recipient) use ($url, $appointment) {
            $mail = $notification->toMail($recipient);
            $this->assertSame($url, $mail->actionUrl);
            $this->assertSame('Confirmar mi cita', $mail->actionText);
            $this->assertSame('notifications', $notification->queue);
            $this->assertSame('database', $notification->connection);
            $this->assertStringNotContainsString($appointment->customerConfirmationToken, implode(' ', $mail->introLines));
            $this->assertStringNotContainsString($appointment->public_reference, implode(' ', $mail->introLines));

            return true;
        });
        $before = $appointment->fresh()->getAttributes();
        $this->get($url)->assertOk()->assertSee('Tu reserva quedó verificada correctamente')->assertSee('El negocio revisará tu solicitud')
            ->assertDontSee($appointment->customer_email)->assertDontSee($appointment->customer_name)->assertDontSee($appointment->customerConfirmationToken)
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $verified = $appointment->fresh();
        $this->assertNotNull($verified->customer_confirmed_at);
        $this->assertSame('pending', $verified->status);
        $this->assertSame(array_diff_key($before, array_flip(['customer_confirmed_at', 'updated_at'])),
            array_diff_key($verified->getAttributes(), array_flip(['customer_confirmed_at', 'updated_at'])));
        $this->travel(5)->minutes();
        $this->get($url)->assertOk()->assertSee('Tu reserva ya fue verificada');
        $this->assertTrue($verified->customer_confirmed_at->eq($appointment->fresh()->customer_confirmed_at));
    }

    public function test_tokens_cannot_verify_a_different_appointment_or_organization(): void
    {
        $this->requireConfirmation();
        Notification::fake();
        $one = $this->book();
        $two = $this->book(['time' => '10:00']);
        $this->assertNotSame($one->customerConfirmationToken, $two->customerConfirmationToken);
        $this->get(route('booking.verify', [$this->organization->slug, $two->public_reference, $one->customerConfirmationToken]))->assertNotFound()->assertSee('Enlace no válido');
        $other = Organization::create(['name' => 'Otro', 'slug' => 'otro']);
        $this->get(route('booking.verify', [$other->slug, $one->public_reference, $one->customerConfirmationToken]))->assertNotFound();
        $this->get(route('booking.verify', [$this->organization->slug, $one->public_reference, str_repeat('x', 64)]))->assertNotFound();
        $this->get(route('booking.verify', [$this->organization->slug, $one->public_reference, $one->public_reference]))->assertNotFound();
        $this->assertNull($one->fresh()->customer_confirmed_at);
        $this->assertNull($two->fresh()->customer_confirmed_at);
    }

    public function test_expired_and_cancelled_reservations_cannot_be_verified(): void
    {
        $this->requireConfirmation();
        Notification::fake();
        $appointment = $this->book();
        $cancelled = $this->book(['time' => '10:00']);
        $cancelled->update(['status' => 'cancelled']);
        $this->get($this->verificationUrl($cancelled))->assertStatus(410)->assertSee('Enlace vencido');
        $this->travelTo($appointment->starts_at);
        $this->get($this->verificationUrl($appointment))->assertStatus(410)->assertSee('Enlace vencido');
        $this->assertNull($appointment->fresh()->customer_confirmed_at);
        $this->assertNull($cancelled->fresh()->customer_confirmed_at);
    }

    public function test_receipt_masks_email_and_hides_personal_data_and_technical_reference(): void
    {
        $this->requireConfirmation();
        Notification::fake();
        $appointment = $this->book();
        $this->get(route('booking.confirmation', [$this->organization->slug, $appointment->public_reference]))
            ->assertOk()->assertSee('Tu cita está casi lista')->assertSee('c***@example.com')
            ->assertDontSee('cliente@example.com')->assertDontSee('Cliente Prueba')->assertDontSee('5512345678')
            ->assertDontSee($appointment->public_reference)->assertDontSee($appointment->customerConfirmationToken);
    }

    public function test_optional_confirmation_keeps_email_optional_and_existing_reservations_keep_their_setting(): void
    {
        Notification::fake();
        $appointment = $this->book(['customer_email' => null]);
        $this->assertFalse($appointment->fresh()->requires_customer_confirmation);
        $this->assertNull($appointment->confirmation_token_hash);
        $this->requireConfirmation();
        $this->get(route('booking.confirmation', [$this->organization->slug, $appointment->public_reference]))
            ->assertOk()->assertSee('Tu cita está registrada')->assertDontSee('Revisa tu correo');
        Notification::assertNothingSent();
        $required = $this->book(['time' => '10:00']);
        $this->organization->forceFill(['requires_customer_confirmation' => false])->save();
        $this->get($this->verificationUrl($required))->assertOk();
    }

    public function test_unverified_reservation_still_blocks_overlapping_bookings_and_delivery_config_is_rechecked(): void
    {
        $this->requireConfirmation();
        Notification::fake();
        $this->book();
        $this->assertValidation('time', fn () => $this->book(['time' => '09:15']));
        config(['notifications.email_enabled' => false]);
        $this->assertValidation('customer_email', fn () => $this->book(['time' => '10:00']));
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_confirmation_secret_is_encrypted_in_the_existing_durable_queue(): void
    {
        $this->requireConfirmation();
        $appointment = $this->book();
        $job = DB::table('jobs')->where('queue', 'notifications')->first();
        $this->assertNotNull($job);
        $this->assertStringNotContainsString($appointment->customerConfirmationToken, $job->payload);
        $command = Crypt::decryptString(json_decode($job->payload, true)['data']['command']);
        $this->assertStringContainsString($this->verificationUrl($appointment), $command);
        $this->assertStringContainsString(SendQueuedNotifications::class, $command);
    }
}

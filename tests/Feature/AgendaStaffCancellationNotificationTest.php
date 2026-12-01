<?php

namespace Tests\Feature;

use App\Notifications\AppointmentCancelled;
use App\Services\AgendaConfigurationService;
use Tests\Concerns\RebuildsDisposableDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class AgendaStaffCancellationNotificationTest extends TestCase
{
    use CreatesSaas { setUp as private setUpSaas; }
    use RebuildsDisposableDatabase;

    protected function setUp(): void
    {
        $this->setUpSaas();
        $this->ra['appointments']->update(['customer_email' => 'consumer@example.test']);
        config(['notifications.email_enabled' => true, 'notifications.queue_connection' => 'database', 'mail.default' => 'array']);
    }

    private function deactivate(): void
    {
        app(AgendaConfigurationService::class)->toggle($this->ra['staff'], ['is_active' => 0, 'confirm_cancellations' => 1, 'expected_future_count' => 1]);
    }

    public function test_notice_dispatches_only_after_commit_and_retries_do_not_duplicate_it(): void
    {
        Notification::fake();
        DB::beginTransaction();
        $this->deactivate();
        Notification::assertNothingSent();
        DB::commit();
        Notification::assertSentOnDemand(AppointmentCancelled::class, function ($notice, $channels, $notifiable) {
            $this->assertTrue($notice->shouldSend($notifiable, $channels[0]));
            $this->assertSame(route('booking.show', $this->a->slug), $notice->toMail($notifiable)->actionUrl);
            return true;
        });
        $this->deactivate();
        Notification::assertSentOnDemandTimes(AppointmentCancelled::class, 1);
        $this->assertSame('queued', $this->ra['appointments']->fresh()->cancellation_notice_status);
    }

    public function test_outer_rollback_does_not_send_any_notice_or_cancel_reservations(): void
    {
        Notification::fake();
        DB::beginTransaction();
        $this->deactivate();
        DB::rollBack();
        Notification::assertNothingSent();
        $this->assertSame('pending', $this->ra['appointments']->fresh()->status);
        $this->assertTrue($this->ra['staff']->fresh()->is_active);
    }

    public function test_dispatch_failure_keeps_cancellation_and_records_manual_follow_up(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('simulated queue failure'));
        $this->deactivate();
        $this->assertSame('cancelled', $this->ra['appointments']->fresh()->status);
        $this->assertSame('failed', $this->ra['appointments']->fresh()->cancellation_notice_status);
        $this->assertFalse($this->ra['staff']->fresh()->is_active);
    }

    public function test_exhausted_mail_retries_are_recorded_without_changing_cancellation(): void
    {
        Notification::fake();
        $this->deactivate();
        Notification::assertSentOnDemand(AppointmentCancelled::class, function ($notice) {
            $notice->failed(new \RuntimeException('mail unavailable'));
            return true;
        });
        $this->assertSame('failed', $this->ra['appointments']->fresh()->cancellation_notice_status);
        $this->assertSame('cancelled', $this->ra['appointments']->fresh()->status);
    }
}

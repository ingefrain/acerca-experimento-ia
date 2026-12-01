<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\BillingEvent;
use App\Models\User;
use App\Notifications\AccountActivationInvitation;
use App\Notifications\AppointmentCreated;
use App\Notifications\AppointmentCreatedForBusiness;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\FoundationNotification;
use App\Notifications\InternalAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

class NotificationDispatcher
{
    public function afterCommit(callable $send): void
    {
        $safe = function () use ($send) {
            try {
                $send();
            } catch (Throwable) {
                Log::warning('notifications.dispatch', ['result' => 'dispatch_failed']);
            }
        };
        try {
            if (DB::transactionLevel() > 0) {
                DB::afterCommit($safe);
            } else {
                $safe();
            }
        } catch (Throwable) {
            Log::warning('notifications.dispatch', ['result' => 'dispatch_failed']);
        }
    }

    public function appointment(Appointment $appointment): void
    {
        if (! $this->emailEnabled()) {
            return;
        }
        $this->afterCommit(function () use ($appointment) {
            $appointment->loadMissing('organization');
            if ($appointment->organization->email) {
                $this->email($appointment->organization->email, new AppointmentCreatedForBusiness($appointment->id, $appointment->organization_id));
            }
        });
        if (! $appointment->customer_email) {
            return;
        }
        $this->afterCommit(function () use ($appointment) {
            $appointment->loadMissing(['organization', 'service', 'staffMember']);
            $this->email($appointment->customer_email, new AppointmentCreated([
                'id' => $appointment->id, 'organization_id' => $appointment->organization_id,
                'business' => $appointment->organization->name, 'service' => $appointment->service->name,
                'staff' => $appointment->staffMember->name,
                'when' => $appointment->starts_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i'),
                'confirmation_url' => $appointment->customerConfirmationToken
                    ? app(AppointmentCustomerConfirmation::class)->url($appointment, $appointment->customerConfirmationToken) : null,
            ]));
        });
    }

    public function leadForBusiness(\App\Models\Lead $lead): void
    {
        if (! $lead->organization_id || ! $this->emailEnabled()) return;
        $this->afterCommit(function () use ($lead) {
            $organization = \App\Models\Organization::withoutGlobalScope('tenant')->find($lead->organization_id);
            if ($organization?->is_active && filter_var($organization->email, FILTER_VALIDATE_EMAIL)) {
                $this->email($organization->email, new \App\Notifications\LeadCreatedForBusiness($lead->id, $organization->id));
            }
        });
    }

    public function activation(string $email, string $url, string $business): void
    {
        if ($this->emailEnabled()) {
            $this->afterCommit(fn () => $this->email($email, new AccountActivationInvitation($url, $business)));
        }
    }

    public function appointmentCancelled(Appointment $appointment): void
    {
        $valid = filter_var($appointment->customer_email, FILTER_VALIDATE_EMAIL) !== false;
        if (! $valid || ! $this->canDeliverEmail()) {
            $appointment->forceFill(['cancellation_notice_status' => 'manual'])->save();
            return;
        }
        $this->afterCommit(function () use ($appointment) {
            try {
                $appointment->loadMissing('organization');
                $this->email($appointment->customer_email, new \App\Notifications\AppointmentCancelled([
                    'id' => $appointment->id, 'organization_id' => $appointment->organization_id,
                    'cancelled_at' => $appointment->cancelled_at->toDateTimeString(),
                    'business' => $appointment->organization->name,
                    'when' => $appointment->starts_at->setTimezone(config('acerca.timezone'))->format('d/m/Y H:i'),
                    'url' => route('booking.show', $appointment->organization->slug),
                ]));
                Appointment::whereKey($appointment->id)->where('cancellation_notice_status', 'pending')
                    ->update(['cancellation_notice_status' => 'queued']);
            } catch (Throwable) {
                $appointment->forceFill(['cancellation_notice_status' => 'failed'])->save();
                Log::warning('notifications.dispatch', ['result' => 'dispatch_failed']);
            }
        });
    }

    private function emailEnabled(): bool
    {
        return config('notifications.email_enabled') && in_array(config('mail.default'), ['smtp', 'array'], true);
    }

    public function supportRequestCreated(\App\Models\SupportRequest $support): void
    {
        if (! $this->emailEnabled()) return;
        $this->afterCommit(fn () => $this->email('admin@acerca.mx', new \App\Notifications\SupportRequestReceived($support->id)));
        if ($support->contact_email) {
            $this->afterCommit(fn () => $this->email($support->contact_email, new \App\Notifications\SupportRequestReceived($support->id, true)));
        }
    }

    public function canDeliverEmail(): bool
    {
        try {
            $this->assertQueue();

            return $this->emailEnabled();
        } catch (RuntimeException) {
            return false;
        }
    }

    private function email(string $email, FoundationNotification $notification): void
    {
        $this->assertQueue();
        Notification::route('mail', $email)->notify($notification);
    }

    public function internal(string $event, int $recordId, ?int $organizationId = null, ?string $identity = null): void
    {
        if (! config('notifications.internal_enabled') && ! config('notifications.telegram.enabled')) {
            return;
        }
        $this->afterCommit(function () use ($event, $recordId, $organizationId, $identity) {
            $this->assertQueue();
            $alert = new InternalAlert($event, $recordId, $organizationId);
            $key = 'notifications:'.hash('sha256', $event.'|'.($identity ?? $recordId).'|'.$organizationId);
            if (config('notifications.internal_enabled')) {
                User::where('is_super_admin', true)->where('is_active', true)->each(function (User $user) use ($alert, $key) {
                    $this->once($key.':user:'.$user->id, fn () => $user->notify(clone $alert));
                });
            }
            if (config('notifications.telegram.enabled')) {
                $this->once($key.':telegram', fn () => Notification::route(TelegramChannel::class, 'internal')->notify(clone $alert));
            }
        });
    }

    private function once(string $key, callable $send): void
    {
        if (! Cache::add($key, true, now()->addDays(30))) {
            return;
        }
        try {
            $send();
        } catch (Throwable) {
            Cache::forget($key);
            Log::warning('notifications.dispatch', ['result' => 'dispatch_failed']);
        }
    }

    private function assertQueue(): void
    {
        $driver = config('queue.connections.'.config('notifications.queue_connection').'.driver');
        if (config('notifications.queue_connection') === 'billing_database' || ! in_array($driver, ['database', 'redis', 'sqs', 'beanstalkd'], true)) {
            throw new RuntimeException('notifications_durable_queue_required');
        }
    }

    public function billingEvent(BillingEvent $event): void
    {
        // Called only after provider validation / persistence. Never alert on unsigned incoming traffic.
        if ($event->status === 'processed' && data_get($event->payload, 'payment_status') === 'rejected') {
            $this->internal('payment_failed', $event->id, $event->organization_id,
                implode('|', [$event->provider, $event->provider_environment, $event->provider_account_id, data_get($event->payload, 'payment_id')]));
        } elseif ($event->status === 'failed' && $event->attempts >= 3) {
            $this->internal('webhook_failed', $event->id, $event->organization_id);
        }
    }
}

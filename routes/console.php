<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('notifications:subscriptions')->hourly()->timezone(config('acerca.timezone'))->withoutOverlapping();
Schedule::command('billing:reconcile-pending-checkouts')->everyFiveMinutes()->withoutOverlapping(10);

// A bounded, independent process: never consumes Billing/Notifications queues.
Schedule::command('menus:process-pdf')->everyMinute()->runInBackground()->withoutOverlapping(10);

Artisan::command('loyalty:purge-bindings', function () {
    app(\App\Services\LoyaltyBindings::class)->maintainAll();
    $this->info('Vinculaciones vencidas y datos temporales depurados.');
})->purpose('Depurar datos temporales de vinculaciones después de 24 horas');
Schedule::command('loyalty:purge-bindings')->hourly()->withoutOverlapping(30);

\Illuminate\Support\Facades\Schedule::call(fn () => app(\App\Services\SitePresence::class)->prune())->name('presence-prune')->everyMinute();

// Opt-in; reuses the notifications queue. No worker/cron changes are installed here.
Schedule::command('notifications:web-push-review')->everyMinute()->when(fn()=>config('notifications.web_push.enabled')===true)->withoutOverlapping(5);

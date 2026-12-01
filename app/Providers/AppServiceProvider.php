<?php

namespace App\Providers;

use App\Billing\BillingGateway;
use App\Billing\MercadoPagoBillingGateway;
use App\Models\Appointment;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\SmartLink;
use App\Models\User;
use App\Services\ContractedModules;
use App\Services\NotificationDispatcher;
use App\Tenancy\OrganizationContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(OrganizationContext::class);
        $this->app->scoped(\App\Attendance\EmployeeContext::class);
        $this->app->bind(BillingGateway::class, MercadoPagoBillingGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Push destinations are separate from labor credentials and offline evidence.
        foreach ([\Illuminate\Auth\Events\Login::class,\Illuminate\Auth\Events\Logout::class] as $eventClass) {
            \Illuminate\Support\Facades\Event::listen($eventClass,function($event){
                if (!config('notifications.web_push.enabled')) return;
                $secret=request()->cookie(\App\Notifications\WebPush\Subscriptions::COOKIE);
                if (is_string($secret)&&preg_match('/^[a-f0-9]{64}$/D',$secret)) \App\Notifications\WebPush\Subscriptions::changeOwner(hash('sha256',$secret),$event instanceof \Illuminate\Auth\Events\Login?$event->user->id:null);
            });
        }
        // Separate operation budgets. Encrypted cookies have already been decrypted by middleware.
        // A terminal's password/PIN attempt guards remain independently enforced in the domain.
        foreach ([5, 10, 30, 40, 60] as $maximum) {
            RateLimiter::for('labor-terminal-'.$maximum, function (Request $request) use ($maximum) {
                $org = (string) $request->route('org');
                $secret = (string) $request->cookie('acerca_labor_kiosk', '');
                $actor = $secret !== '' ? 'terminal:'.hash('sha256', $secret)
                    : ($request->user() ? 'user:'.$request->user()->id : 'ip:'.$request->ip());
                return Limit::perMinute($maximum)->by($request->route()->getName().':'.$org.':'.$actor);
            });
        }
        RateLimiter::for('identity-page' , fn (Request $request) => Limit::perMinute(60)->by('identity-page:'.$request->ip()));
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('app.url'), '/').'/reset-password/'.rawurlencode($token).'?'.http_build_query(['email' => $user->getEmailForPasswordReset()]));
        RateLimiter::for('password-recovery', fn (Request $request) => [
            Limit::perMinute(5)->by('password-ip:'.$request->ip()),
            Limit::perHour(3)->by('password-email:'.hash('sha256', mb_strtolower(trim((string) $request->input('email', ''))))),
        ]);
        Blade::directive('formStart', function ($expression) {
            return '<?php $formState = new \App\Support\FormState('.$expression.'); ?><input type="hidden" name="_form" value="<?php echo e($formState->identity); ?>">';
        });
        Blade::directive('fieldAttributes', fn ($expression) => '<?php echo $formState->attributes('.$expression.'); ?>');
        Blade::directive('fieldError', fn ($expression) => '<?php echo $formState->feedback('.$expression.'); ?>');
        Lead::created(function ($lead) {
            app(NotificationDispatcher::class)->internal('lead_created', $lead->id, $lead->organization_id);
            app(NotificationDispatcher::class)->leadForBusiness($lead);
        });
        Payment::created(fn ($payment) => app(NotificationDispatcher::class)->internal('payment_received', $payment->id, $payment->organization_id));
        Appointment::created(fn ($appointment) => app(NotificationDispatcher::class)->appointment($appointment));
        Gate::define('internal', fn (User $user) => $user->is_active && $user->is_super_admin);
        Gate::define('commercial-action', fn (User $user, string $action) => \App\Services\CommercialAccess::allows($user, $action));
        Gate::define('contracted-module', fn (User $user, string $module) => app(ContractedModules::class)->allows($user, $module));
        Gate::define('operate', fn (User $user) => Gate::allows('create', SmartLink::class));
        RateLimiter::for('loyalty-cookie-check', fn (Request $request) => Limit::perMinute(20)->by('loyalty-cookie:'.$request->ip()));
        RateLimiter::for('loyalty-binding-write', fn (Request $request) => Limit::perMinute(10)->by('loyalty-binding-write:'.$request->ip()));
        RateLimiter::for('contact', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('support', fn (Request $request) => [
            Limit::perMinute(5)->by('support:user:'.$request->user()->id),
            Limit::perDay(20)->by('support:daily:'.$request->user()->id),
        ]);
    }
}

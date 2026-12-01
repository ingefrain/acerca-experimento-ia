<?php

use App\Http\Middleware\AuthorizeAdmin;
use App\Http\Middleware\SetOrganizationContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\SiteIdentity::class);
        $middleware->web(append: [\App\Http\Middleware\LaborKioskIsolation::class,\App\Http\Middleware\CheckCredentialVersion::class, \App\Http\Middleware\ObserveSitePresence::class], replace: [\Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\PresenceSession::class]);
        $middleware->web(prepend: [\App\Http\Middleware\HideExperimentalLoyaltyDemo::class]);
        $middleware->validateCsrfTokens(except: ['webhooks/mercadopago']);
        $middleware->redirectUsersTo(function (\Illuminate\Http\Request $request) {
            if (app(\App\Attendance\EmployeeAccess::class)->personalLanding($request->user())) {
                return route('employee.home');
            }
            // Preserve the framework's existing fallback for every legacy account.
            foreach (['dashboard', 'home'] as $uri) {
                if (\Illuminate\Support\Facades\Route::has($uri)) return route($uri);
            }
            foreach (['dashboard', 'home'] as $uri) {
                if (isset(\Illuminate\Support\Facades\Route::getRoutes()->get('GET')[$uri])) return '/'.$uri;
            }
            return '/';
        });
        $middleware->alias(['organization.context' => SetOrganizationContext::class, 'admin.authorize' => AuthorizeAdmin::class]);
        $middleware->prependToPriorityList(SubstituteBindings::class, SetOrganizationContext::class);
        $middleware->prependToPriorityList(SetOrganizationContext::class, \App\Http\Middleware\ExperimentalLoyaltyDemo::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, AuthorizeAdmin::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function ($response) {
            if (request()->routeIs('employee.*', 'admin.employee-access.*','labor.flow.*','labor.plate*', 'identity.*')) {
                $response->headers->set('Cache-Control', 'private, no-store');
                $response->headers->set('Referrer-Policy', request()->routeIs('labor.flow.*','labor.plate*') ? 'same-origin' : 'no-referrer');
                $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            }
            return app(\App\Http\Middleware\SiteIdentity::class)->decorate($response);
        });
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $error, \Illuminate\Http\Request $request) {
            if ($error->getStatusCode() === 419 && $request->is('fidelizacion/negocio/*')) {
                return response()->view('loyalty.device', ['page' => ['business' => 'ACERCA'], 'codigo' => (string) $request->route('codigo'), 'screen' => 'session'])->header('Cache-Control', 'private, no-store')->setStatusCode(419);
            }
        });
        $exceptions->dontFlash(['pin','capture_context','current_password','geo','token', 'recovery_code', 'card_token_id', 'payer_email', 'card_number', 'cardNumber', 'security_code', 'securityCode', 'cvv']);
    })->create();

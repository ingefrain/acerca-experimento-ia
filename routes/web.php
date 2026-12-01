<?php

use App\Http\Controllers\AccountActivationController;
use App\Http\Controllers\Admin\AgendaSetupController;
use App\Http\Controllers\Admin\AppointmentController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\ClientCheckoutController;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\ClientOnboardingController;
use App\Http\Controllers\Admin\ClientSetupController;
use App\Http\Controllers\Admin\CommercialSolutionController;
use App\Http\Controllers\Admin\CommercialTermsController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\GlobalSearchController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\LegalDocumentController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\MenuCategoryController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\MenuItemController;
use App\Http\Controllers\Admin\MenuMediaController;
use App\Http\Controllers\Admin\MercadoPagoController;
use App\Http\Controllers\Admin\MicrositeController;
use App\Http\Controllers\Admin\MicrositeLinkController;
use App\Http\Controllers\Admin\MyBusinessController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\OrganizationCheckoutBlockController;
use App\Http\Controllers\Admin\OrganizationContextController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\PrivacyController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\SmartLinkController as AdminSmartLinkController;
use App\Http\Controllers\Admin\StaffMemberController;
use App\Http\Controllers\Admin\StaffScheduleController;
use App\Http\Controllers\Admin\SubscriptionCancellationController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\WelcomeController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MercadoPagoWebhookController;
use App\Http\Controllers\PublicMenuController;
use App\Http\Controllers\PublicMicrositeController;
use App\Http\Controllers\SmartLinkController;
use App\Http\Middleware\EnsurePublicBookingAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/mercadopago', MercadoPagoWebhookController::class)->name('webhooks.mercadopago');

Route::get('/n/{code}', \App\Http\Controllers\SellerCardRedirectController::class)->where('code','[a-f0-9]{48}')->middleware('throttle:120,1')->name('cards.public');
Route::get('/t/{code}', SmartLinkController::class);

// Public registration entry shares the session and CSRF protection of the existing form.
Route::get('/fidelizacion/negocio/{codigo}', \App\Http\Controllers\PublicLoyaltyPortalController::class)
    ->middleware('throttle:60,1')->name('loyalty.portal');

Route::prefix('fidelizacion/negocio/{codigo}')->middleware('throttle:60,1')->group(function () {
    Route::get('visitas/{solicitud?}', [\App\Http\Controllers\PublicLoyaltyVisitRequestController::class, 'show'])->whereNumber('solicitud')->name('loyalty.visits.show');
    Route::post('visitas', [\App\Http\Controllers\PublicLoyaltyVisitRequestController::class, 'store'])->middleware('throttle:loyalty-binding-write')->name('loyalty.visits.store');
    Route::get('cookies/iniciar', [\App\Http\Controllers\PublicLoyaltyCookieController::class, 'start'])->withoutMiddleware([\Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:loyalty-cookie-check')->name('loyalty.cookies.start');
    Route::get('cookies/comprobar', [\App\Http\Controllers\PublicLoyaltyCookieController::class, 'check'])->withoutMiddleware([\Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:loyalty-cookie-check')->name('loyalty.cookies.check');
    Route::get('cookies/ayuda', [\App\Http\Controllers\PublicLoyaltyCookieController::class, 'help'])->name('loyalty.cookies.help');
    Route::post('acceso/renovar', [\App\Http\Controllers\PublicLoyaltyDeviceController::class, 'renew'])->middleware('throttle:loyalty-binding-write')->name('loyalty.device.renew.submit');
    Route::post('acceso/olvidar', [\App\Http\Controllers\PublicLoyaltyDeviceController::class, 'forget'])->middleware('throttle:loyalty-binding-write')->name('loyalty.device.forget.submit');
    Route::get('acceso/renovar', [\App\Http\Controllers\PublicLoyaltyDeviceController::class, 'renewForm'])->name('loyalty.device.renew');
    Route::get('acceso/olvidar', [\App\Http\Controllers\PublicLoyaltyDeviceController::class, 'forgetForm'])->name('loyalty.device.forget');
    Route::post('acceso/aviso', [\App\Http\Controllers\PublicLoyaltyDeviceController::class, 'notice'])->name('loyalty.device.notice');
    Route::get('registro', [\App\Http\Controllers\PublicLoyaltyBindingController::class, 'register'])->name('loyalty.binding.register');
    Route::post('registro', [\App\Http\Controllers\PublicLoyaltyBindingController::class, 'submit'])->middleware('throttle:loyalty-binding-write')->name('loyalty.binding.submit');
    Route::get('estado', [\App\Http\Controllers\PublicLoyaltyBindingController::class, 'status'])->name('loyalty.binding.status');
    Route::post('completar', [\App\Http\Controllers\PublicLoyaltyBindingController::class, 'redeem'])->middleware('throttle:loyalty-binding-write')->name('loyalty.binding.redeem');
    Route::post('aviso', [\App\Http\Controllers\PublicLoyaltyBindingController::class, 'notice'])->name('loyalty.binding.notice');
    Route::get('tarjeta', [\App\Http\Controllers\PublicLoyaltyBindingController::class, 'card'])->name('loyalty.binding.card');
});

Route::get('/fidelizacion/{token}', \App\Http\Controllers\PublicLoyaltyController::class)
    ->middleware('throttle:60,1')->name('loyalty.public');

Route::middleware('guest')->group(function () {
    Route::get('/activate-account/{token}', [AccountActivationController::class, 'show'])->middleware('throttle:30,1')->name('activation.show');
    Route::post('/activate-account/{token}', [AccountActivationController::class, 'store'])->middleware('throttle:10,1')->name('activation.store');
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
    Route::get('/forgot-password', [\App\Http\Controllers\PasswordRecoveryController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [\App\Http\Controllers\PasswordRecoveryController::class, 'email'])->middleware('throttle:password-recovery')->name('password.email');
    Route::get('/reset-password/{token}', [\App\Http\Controllers\PasswordRecoveryController::class, 'show'])->middleware('throttle:30,1')->name('password.reset');
    Route::post('/reset-password', [\App\Http\Controllers\PasswordRecoveryController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

Route::post('/presence/heartbeat', [\App\Http\Controllers\SitePresenceController::class, 'heartbeat'])->middleware('auth.session')->name('presence.heartbeat');

Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

require __DIR__.'/identity.php';

Route::prefix('mi-espacio')->name('employee.')->middleware(['auth', 'auth.session', \App\Http\Middleware\EmployeePersonalContext::class])->group(function () {
    Route::get('/', [\App\Http\Controllers\Employee\PortalController::class, 'home'])->name('home');
    Route::get('organizaciones', [\App\Http\Controllers\Employee\PortalController::class, 'organizations'])->name('organizations');
    Route::post('contexto', [\App\Http\Controllers\Employee\PortalController::class, 'switch'])->middleware('throttle:30,1')->name('context');
    Route::post('accesos/{grant}/aceptar', [\App\Http\Controllers\Employee\PortalController::class, 'accept'])->whereNumber('grant')->middleware('throttle:5,1')->name('access.accept');
    Route::get('cuenta/seguridad', [\App\Http\Controllers\Employee\PortalController::class, 'security'])->name('security');
    Route::put('cuenta/password', [\App\Http\Controllers\Employee\PortalController::class, 'password'])->middleware('throttle:5,1')->name('password.update');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'auth.session', 'organization.context', 'admin.authorize'])->group(function () {
    Route::get('employee-access', [\App\Http\Controllers\Admin\EmployeeAccessController::class, 'index'])->name('employee-access.index');
    Route::post('employee-access', [\App\Http\Controllers\Admin\EmployeeAccessController::class, 'store'])->middleware('throttle:10,1')->name('employee-access.store');
    Route::patch('employee-access/{grant}', [\App\Http\Controllers\Admin\EmployeeAccessController::class, 'update'])->whereNumber('grant')->middleware('throttle:10,1')->name('employee-access.update');
    Route::get('/', function (Request $request) {
        if ($request->session()->pull('client_checkout_home_relay', false)) {
            return redirect()->route('admin.client-checkout.return');
        }

        return redirect()->route('admin.dashboard');
    })->name('home');

    Route::get('activity', [\App\Http\Controllers\SitePresenceController::class, 'index'])->name('activity.index');
    Route::get('activity/status', [\App\Http\Controllers\SitePresenceController::class, 'status'])->name('activity.status');
    Route::view('settings', 'admin.settings')->name('settings');
    Route::get('support', [\App\Http\Controllers\Admin\SupportController::class, 'index'])->name('support.index');
    Route::post('support', [\App\Http\Controllers\Admin\SupportController::class, 'store'])->middleware('throttle:support')->name('support.store');
    Route::get('support/{folio}', [\App\Http\Controllers\Admin\SupportController::class, 'show'])->whereUlid('folio')->name('support.show');
    Route::patch('support/{folio}', [\App\Http\Controllers\Admin\SupportController::class, 'status'])->whereUlid('folio')->middleware('throttle:30,1')->name('support.status');
    Route::post('loyalty/customers/{customer}/devices/{device}/revoke', [\App\Http\Controllers\Admin\LoyaltyDeviceController::class, 'revoke'])->whereNumber(['customer', 'device'])->middleware('throttle:30,1')->name('loyalty.devices.revoke');
    Route::get('loyalty/qr', [\App\Http\Controllers\Admin\LoyaltyQrController::class, 'show'])->name('loyalty.qr.show');
    Route::get('loyalty/qr/pending', [\App\Http\Controllers\Admin\LoyaltyQrController::class, 'pending'])->middleware('throttle:30,1')->name('loyalty.qr.pending');
    Route::get('loyalty/qr.png', [\App\Http\Controllers\Admin\LoyaltyQrController::class, 'image'])->middleware('throttle:30,1')->name('loyalty.qr.image');
    Route::get('loyalty/bindings', [\App\Http\Controllers\Admin\LoyaltyBindingController::class, 'index'])->name('loyalty.bindings.index');
    Route::post('loyalty/bindings/{id}/resolve', [\App\Http\Controllers\Admin\LoyaltyBindingController::class, 'resolve'])->whereNumber('id')->middleware('throttle:30,1')->name('loyalty.bindings.resolve');
    Route::get('loyalty/requests', [\App\Http\Controllers\Admin\LoyaltyVisitRequestController::class, 'index'])->name('loyalty.requests.index');
    Route::post('loyalty/requests/demo', [\App\Http\Controllers\Admin\LoyaltyVisitRequestController::class, 'demo'])->middleware(\App\Http\Middleware\ExperimentalLoyaltyDemo::class)->name('loyalty.requests.demo');
    Route::post('loyalty/requests/{id}/approve', [\App\Http\Controllers\Admin\LoyaltyVisitRequestController::class, 'approve'])->whereNumber('id')->name('loyalty.requests.approve');
    Route::post('loyalty/requests/{id}/reject', [\App\Http\Controllers\Admin\LoyaltyVisitRequestController::class, 'reject'])->whereNumber('id')->name('loyalty.requests.reject');
    Route::get('loyalty', [\App\Http\Controllers\Admin\LoyaltyController::class, 'index'])->name('loyalty.index');
    Route::get('loyalty/customers/suggestions', [\App\Http\Controllers\Admin\LoyaltyController::class, 'suggestions'])->name('loyalty.customers.suggestions');
    Route::get('loyalty/capacity', [\App\Http\Controllers\Admin\LoyaltyController::class, 'capacity'])->name('loyalty.capacity');
    Route::post('loyalty/capacity', [\App\Http\Controllers\Admin\LoyaltyController::class, 'changeTier'])->name('loyalty.capacity.change');
    Route::post('loyalty/capacity/initialize', [\App\Http\Controllers\Admin\LoyaltyController::class, 'initializeCapacity'])->name('loyalty.capacity.initialize');
    Route::get('loyalty/cleanup', [\App\Http\Controllers\Admin\LoyaltyController::class, 'cleanup'])->name('loyalty.cleanup');
    Route::post('loyalty/customers/state', [\App\Http\Controllers\Admin\LoyaltyController::class, 'customerState'])->name('loyalty.customers.state');
    Route::post('loyalty/customers/{loyaltyCustomer}/public-link', [\App\Http\Controllers\Admin\LoyaltyController::class, 'publicLink'])->name('loyalty.public-link');
    Route::get('loyalty/customers/{loyaltyCustomer}/qr', [\App\Http\Controllers\Admin\LoyaltyController::class, 'publicQr'])->name('loyalty.qr');
    Route::post('loyalty/customers/{loyaltyCustomer}/visits', [\App\Http\Controllers\Admin\LoyaltyController::class, 'storeVisit'])->whereNumber('loyaltyCustomer')->name('loyalty.visits.store');
    Route::post('loyalty/customers/{loyaltyCustomer}/visits/{loyaltyVisit}/void', [\App\Http\Controllers\Admin\LoyaltyController::class, 'voidVisit'])->whereNumber(['loyaltyCustomer', 'loyaltyVisit'])->name('loyalty.visits.void');
    Route::post('loyalty/customers/{loyaltyCustomer}/rewards/{loyaltyReward}/redeem', [\App\Http\Controllers\Admin\LoyaltyController::class, 'redeemReward'])->whereNumber(['loyaltyCustomer', 'loyaltyReward'])->name('loyalty.rewards.redeem');
    Route::put('loyalty/configuration/logo', [\App\Http\Controllers\Admin\LoyaltyController::class, 'saveLogo'])->name('loyalty.configuration.logo');
    Route::get('loyalty/configuration', [\App\Http\Controllers\Admin\LoyaltyController::class, 'configuration'])->name('loyalty.configuration');
    Route::put('loyalty/configuration', [\App\Http\Controllers\Admin\LoyaltyController::class, 'saveConfiguration'])->name('loyalty.configuration.save');
    Route::post('loyalty/customers', [\App\Http\Controllers\Admin\LoyaltyController::class, 'storeCustomer'])->name('loyalty.customers.store');
    Route::get('loyalty/customers/{loyaltyCustomer}', [\App\Http\Controllers\Admin\LoyaltyController::class, 'showCustomer'])->whereNumber('loyaltyCustomer')->name('loyalty.customers.show');

    Route::get('legal', [LegalDocumentController::class, 'index'])->name('legal.index');
    Route::post('legal', [LegalDocumentController::class, 'store'])->name('legal.store');
    Route::put('legal/{document}', [LegalDocumentController::class, 'update'])->name('legal.update');
    Route::post('legal/{document}/publish', [LegalDocumentController::class, 'publish'])->name('legal.publish');
    Route::post('legal/{document}/archive', [LegalDocumentController::class, 'archive'])->name('legal.archive');
    Route::get('organizations/{organization}/privacy', [LegalDocumentController::class, 'index'])->name('organization-privacy.index');
    Route::post('organizations/{organization}/privacy/documents', [LegalDocumentController::class, 'store'])->name('organization-privacy.store');
    Route::put('organizations/{organization}/privacy/documents/{document}', [LegalDocumentController::class, 'updateOrganization'])->name('organization-privacy.update');
    Route::post('organizations/{organization}/privacy/documents/{document}/publish', [LegalDocumentController::class, 'publishOrganization'])->name('organization-privacy.publish');
    Route::post('organizations/{organization}/privacy/documents/{document}/archive', [LegalDocumentController::class, 'archiveOrganization'])->name('organization-privacy.archive');
    Route::get('privacy-requests', [PrivacyController::class, 'index'])->name('privacy-management.index');
    Route::patch('privacy-requests/{privacyRequest}', [PrivacyController::class, 'update'])->name('privacy-management.update');
    Route::get('account/privacy', [PrivacyController::class, 'show'])->name('privacy.show');
    Route::post('account/privacy/requests', [PrivacyController::class, 'store'])->middleware('throttle:10,1')->name('privacy.store');
    Route::post('account/privacy/accept/{document}', [PrivacyController::class, 'accept'])->name('privacy.accept');
    Route::post('account/close', [PrivacyController::class, 'close'])->middleware('throttle:5,1')->name('privacy.close');
    Route::post('subscriptions/{subscription}/cancel-at-period-end', SubscriptionCancellationController::class)->middleware('throttle:10,1')->name('subscription-cancellation');
    Route::put('organizations/{organization}/setup/verification', [ClientSetupController::class, 'verify'])->name('clients.setup.verify');
    Route::post('organizations/{organization}/setup/complete', [ClientSetupController::class, 'complete'])->name('clients.setup.complete');

    Route::get('welcome', [WelcomeController::class, 'show'])->name('welcome.show');
    Route::post('welcome', [WelcomeController::class, 'complete'])->name('welcome.complete');
    Route::get('my-business', [MyBusinessController::class, 'show'])->name('my-business.show');
    Route::put('my-business', [MyBusinessController::class, 'update'])->name('my-business.update');
    Route::get('clients/create', [ClientOnboardingController::class, 'create'])->name('clients.create');
    Route::post('clients', [ClientOnboardingController::class, 'store'])->name('clients.store');
    Route::match(['GET', 'POST'], 'clients/{organization}/activation-delivery', [ClientOnboardingController::class, 'activationDelivery'])->middleware('throttle:60,1')->name('clients.activation-delivery');
    Route::post('organizations/{organization}/users/{member}/activation', [MemberController::class, 'activation'])->middleware('throttle:10,1')->name('members.activation');
    Route::post('context', [OrganizationContextController::class, 'switch'])->name('context');
    Route::get('account', [OrganizationContextController::class, 'account'])->name('account');
    Route::get('cards', [\App\Http\Controllers\Admin\SellerCardController::class,'index'])->name('cards.index');
    Route::post('cards/batches', [\App\Http\Controllers\Admin\SellerCardController::class,'batch'])->name('cards.batch');
    Route::get('cards/batches/{batch}/export', [\App\Http\Controllers\Admin\SellerCardController::class,'export'])->name('cards.export');
    Route::get('cards/{card}/qr', [\App\Http\Controllers\Admin\SellerCardController::class,'qr'])->name('cards.qr');
    Route::get('cards/{card}', [\App\Http\Controllers\Admin\SellerCardController::class,'show'])->name('cards.show');
    Route::post('cards/{card}/preview', [\App\Http\Controllers\Admin\SellerCardController::class,'preview'])->name('cards.preview');
    Route::post('cards/{card}/assign', [\App\Http\Controllers\Admin\SellerCardController::class,'assign'])->name('cards.assign');
    Route::post('account/commercial-invitations', [OrganizationContextController::class, 'inviteExecutive'])->middleware('can:internal')->name('account.commercial-invitations');
    Route::patch('organizations/{organization}/commercial-acquisition', [OrganizationController::class, 'correctAcquisition'])->middleware('can:internal')->name('organizations.acquisition');
    Route::get('my-subscription/trial-order', [OrganizationContextController::class, 'reviewTrialOrder'])->name('trial.order.review');
    Route::post('my-subscription/trial-order', [OrganizationContextController::class, 'prepareTrialOrder'])->middleware('throttle:10,1')->name('trial.order.store');
    Route::post('my-subscription/trial-plan', [OrganizationContextController::class, 'selectTrialPlan'])->middleware('throttle:10,1')->name('trial.select');
    Route::post('my-subscription/trial-offer', [OrganizationContextController::class, 'changeTrialOffer'])->middleware('throttle:10,1')->name('trial.offer');
    Route::get('my-subscription', [OrganizationContextController::class, 'subscription'])->name('subscription');
    Route::post('account/billing/charges/{charge}/checkout', [ClientCheckoutController::class, 'store'])
        ->middleware('throttle:10,1')->name('client-checkout.store');
    Route::get('account/billing/return', [ClientCheckoutController::class, 'return'])->name('client-checkout.return');
    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('search', GlobalSearchController::class)->name('operations.search');
    Route::get('followups', [OperationsController::class, 'followups'])->name('operations.followups');
    Route::get('activations', [OperationsController::class, 'activations'])->name('operations.activations');
    Route::post('organizations/{organization}/notes', [OperationsController::class, 'note'])->name('operations.notes.store');
    Route::post('organizations/{organization}/followups', [OperationsController::class, 'followup'])->name('operations.followups.store');
    Route::patch('organizations/{organization}/followups/{followup}/complete', [OperationsController::class, 'complete'])->name('operations.followups.complete');
    Route::patch('organizations/{organization}/mercadopago-checkout', OrganizationCheckoutBlockController::class)
        ->name('organizations.mercadopago-checkout.update');
    Route::patch('plans/{plan}/featured', [PlanController::class, 'featured'])->name('plans.featured');
    Route::post('plans/{plan}/mercadopago', [MercadoPagoController::class, 'syncPlan'])->name('mercadopago.plans.sync');
    Route::get('organizations/{organization}/mercadopago', [MercadoPagoController::class, 'show'])->name('mercadopago.show');
    Route::post('organizations/{organization}/mercadopago', [MercadoPagoController::class, 'start'])->middleware('throttle:10,1')->name('mercadopago.start');
    Route::post('subscriptions/{subscription}/mercadopago/cancel', [MercadoPagoController::class, 'cancel'])->name('mercadopago.cancel');
    Route::post('billing-operations/{operation}/sync', [MercadoPagoController::class, 'sync'])->name('mercadopago.sync');
    Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('commercial-solutions', [CommercialSolutionController::class, 'index'])->name('commercial-solutions.index');
    Route::put('commercial-solutions/levels/{level}', [\App\Http\Controllers\Admin\CommercialServiceLevelController::class, 'update'])->name('commercial-solutions.levels.update');
    Route::post('commercial-solutions', [CommercialSolutionController::class, 'store'])->name('commercial-solutions.store');
    Route::put('commercial-solutions/{solution}', [CommercialSolutionController::class, 'update'])->name('commercial-solutions.update');
    Route::put('plans/{plan}/solutions', [CommercialTermsController::class, 'plan'])->name('plans.solutions');
    Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
    Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    Route::post('organizations/{organization}/subscriptions', [SubscriptionController::class, 'store'])->name('subscriptions.store');
    Route::post('organizations/{organization}/subscriptions/reactivate', [SubscriptionController::class, 'reactivate'])->name('subscriptions.reactivate');
    Route::post('organizations/{organization}/trial-offer', [SubscriptionController::class, 'changeTrialOffer'])->middleware('throttle:10,1')->name('subscriptions.trial-offer');
    Route::post('organizations/{organization}/permanent-demo', [SubscriptionController::class, 'permanentDemo'])->name('subscriptions.permanent-demo');
    Route::patch('subscriptions/{subscription}', [SubscriptionController::class, 'update'])->name('subscriptions.update');
    Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('organizations/{organization}/charges', [BillingController::class, 'storeCharge'])->name('charges.store');
    Route::put('organizations/{organization}/charges/{charge}', [BillingController::class, 'updateCharge'])->name('charges.update');
    Route::post('charges/{charge}/payments', [BillingController::class, 'storePayment'])->name('payments.store');
    Route::post('charges/{charge}/waivers', [BillingController::class, 'waive'])->name('charges.waive');
    Route::patch('charges/{charge}/cancel', [BillingController::class, 'cancelCharge'])->name('charges.cancel');
    Route::get('organizations/{organization}/users', [MemberController::class, 'index'])->name('members.index');
    Route::post('organizations/{organization}/users', [MemberController::class, 'store'])->name('members.store');
    Route::patch('organizations/{organization}/users/{member}', [MemberController::class, 'update'])->name('members.update');
    Route::delete('organizations/{organization}/users/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('services/{service}/toggle', [ServiceController::class, 'toggle'])->name('services.toggle');
    Route::resource('services', ServiceController::class)->except('destroy');
    Route::post('staff/{staff}/toggle', [StaffMemberController::class, 'toggle'])->name('staff.toggle');
    Route::put('staff/{staff}/week', [StaffScheduleController::class, 'saveWeek'])->name('staff.week.update');
    Route::post('staff/{staff}/hours', [StaffScheduleController::class, 'storeHour'])->name('staff.hours.store');
    Route::put('staff/{staff}/hours/{hour}', [StaffScheduleController::class, 'updateHour'])->name('staff.hours.update');
    Route::delete('staff/{staff}/hours/{hour}', [StaffScheduleController::class, 'deleteHour'])->name('staff.hours.destroy');
    Route::post('staff/{staff}/blocks', [StaffScheduleController::class, 'storeBlock'])->name('staff.blocks.store');
    Route::delete('staff/{staff}/blocks/{block}', [StaffScheduleController::class, 'deleteBlock'])->name('staff.blocks.destroy');
    Route::resource('staff', StaffMemberController::class)->except('destroy')->parameters(['staff' => 'staff']);
    Route::get('appointments/setup', AgendaSetupController::class)->name('appointments.setup');
    Route::put('appointments/setup/confirmation', [AgendaSetupController::class, 'confirmation'])->name('appointments.confirmation-settings');
    Route::get('appointments/calendar', [AppointmentController::class, 'calendar'])->name('appointments.calendar');
    Route::get('appointments', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::get('appointments/public-qr', [\App\Http\Controllers\Admin\PublicLinkQrController::class, 'agenda'])->name('appointments.public-qr');
    Route::get('appointments/{appointment}', [AppointmentController::class, 'show'])->name('appointments.show');
    Route::patch('appointments/{appointment}/status', [AppointmentController::class, 'status'])->name('appointments.status');
    Route::resource('organizations', OrganizationController::class)->except('destroy');
    Route::get('leads', [LeadController::class, 'index'])->name('leads.index');
    Route::get('leads/public-qr', [\App\Http\Controllers\Admin\PublicLinkQrController::class, 'leads'])->name('leads.public-qr');
    Route::get('leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
    Route::patch('leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
    Route::post('microsites/{microsite}/links', [MicrositeLinkController::class, 'store'])->name('microsites.links.store');
    Route::put('microsites/{microsite}/links/{link}', [MicrositeLinkController::class, 'update'])->name('microsites.links.update');
    Route::post('microsites/{microsite}/links/{link}/toggle', [MicrositeLinkController::class, 'toggle'])->name('microsites.links.toggle');
    Route::resource('microsites', MicrositeController::class)->except('destroy');
    Route::get('microsites/{microsite}/share-qr', [\App\Http\Controllers\Admin\PublicLinkQrController::class, 'microsite'])->name('microsites.share-qr');
    Route::post('menus/{menu}/categories', [MenuCategoryController::class, 'store'])->name('menus.categories.store');
    Route::put('menus/{menu}/categories/{category}', [MenuCategoryController::class, 'update'])->name('menus.categories.update');
    Route::post('menus/{menu}/categories/{category}/toggle', [MenuCategoryController::class, 'toggle'])->name('menus.categories.toggle');
    Route::post('menus/{menu}/categories/{category}/items', [MenuItemController::class, 'store'])->name('menus.items.store');
    Route::put('menus/{menu}/categories/{category}/items/{item}', [MenuItemController::class, 'update'])->name('menus.items.update');
    Route::post('menus/{menu}/categories/{category}/items/{item}/toggle', [MenuItemController::class, 'toggle'])->name('menus.items.toggle');
    Route::post('menus/{menu}/media/drafts', [MenuMediaController::class, 'startDraft'])->name('menus.media.drafts.store');
    Route::post('menus/{menu}/media/drafts/{version}/pages', [MenuMediaController::class, 'uploadPage'])->whereNumber(['version'])->middleware('throttle:40,1')->name('menus.media.pages.store');
    Route::put('menus/{menu}/media/drafts/{version}/pages/order', [MenuMediaController::class, 'reorderPages'])->whereNumber(['version'])->name('menus.media.pages.order');
    Route::put('menus/{menu}/media/drafts/{version}/pages/{page}', [MenuMediaController::class, 'replacePage'])->whereNumber(['version', 'page'])->middleware('throttle:40,1')->name('menus.media.pages.replace');
    Route::delete('menus/{menu}/media/drafts/{version}/pages/{page}', [MenuMediaController::class, 'deletePage'])->whereNumber(['version', 'page'])->name('menus.media.pages.destroy');
    Route::get('menus/{menu}/media/pdf-job', [MenuMediaController::class, 'pdfJob'])->name('menus.media.pdf.job');
    Route::post('menus/{menu}/media/pdf-jobs/{job}/launch', [MenuMediaController::class, 'launchPdf'])->whereUuid('job')->middleware('throttle:10,1')->name('menus.media.pdf.launch');
    Route::post('menus/{menu}/media/pdf-jobs/{job}/retry', [MenuMediaController::class, 'retryPdf'])->whereUuid('job')->middleware('throttle:5,1')->name('menus.media.pdf.retry');
    Route::post('menus/{menu}/media/drafts/{version}/pdf', [MenuMediaController::class, 'uploadPdf'])->whereNumber(['version'])->middleware('throttle:5,1')->name('menus.media.pdf.store');
    Route::delete('menus/{menu}/media/drafts/{version}/pdf', [MenuMediaController::class, 'deletePdf'])->whereNumber(['version'])->name('menus.media.pdf.destroy');
    Route::post('menus/{menu}/media/drafts/{version}/publish', [MenuMediaController::class, 'publish'])->whereNumber(['version'])->name('menus.media.publish');
    Route::post('menus/{menu}/media/products/publish', [MenuMediaController::class, 'publishProducts'])->name('menus.media.products.publish');
    Route::get('menus/{menu}/media/drafts/{version}/thumbnail', [MenuMediaController::class, 'thumbnail'])->whereNumber('version')->name('menus.media.thumbnail');
    Route::get('menus/{menu}/media/drafts/{version}/pages/{page}', [MenuMediaController::class, 'previewImage'])->whereNumber(['version', 'page'])->name('menus.media.preview-image');
    Route::patch('menus/{menu}/status', [MenuController::class, 'updateStatus'])->name('menus.status');
    Route::resource('menus', MenuController::class)->except('destroy');
    Route::get('menus/{menu}/share-qr', [\App\Http\Controllers\Admin\PublicLinkQrController::class, 'menu'])->name('menus.share-qr');
    Route::delete('menus/{menu}', [MenuController::class, 'destroy'])->name('menus.destroy');
    Route::get('smart-links/{smartLink}/share-qr', [\App\Http\Controllers\Admin\PublicLinkQrController::class, 'smartLink'])->name('smart-links.share-qr');
    Route::get('smart-links/next-code', [AdminSmartLinkController::class, 'nextCode'])->name('smart-links.next-code');
    Route::post('smart-links/{smartLink}/toggle', [AdminSmartLinkController::class, 'toggle'])->name('smart-links.toggle');
    Route::post('smart-links/{smartLink}/duplicate', [AdminSmartLinkController::class, 'duplicate'])->name('smart-links.duplicate');
    Route::get('smart-links/{smartLink}/qr.png', [AdminSmartLinkController::class, 'qr'])->name('smart-links.qr');
    Route::get('smart-links/{smartLink}/qr/download', [AdminSmartLinkController::class, 'downloadQr'])->name('smart-links.qr.download');
    Route::resource('smart-links', AdminSmartLinkController::class)->except('destroy')->parameters([
        'smart-links' => 'smartLink',
    ]);
});

Route::view('/', 'landing')->name('landing');
Route::get('/robots.txt', [\App\Http\Controllers\SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'index'])->name('seo.sitemap');
Route::get('/sitemap-commercial.xml', [\App\Http\Controllers\SeoController::class, 'commercial'])->name('seo.commercial');
Route::get('/book/{organizationSlug}', [BookingController::class, 'show'])->middleware(EnsurePublicBookingAccess::class)->name('booking.show');
Route::post('/book/{organizationSlug}/review', [BookingController::class, 'review'])->middleware([EnsurePublicBookingAccess::class, 'throttle:30,1'])->name('booking.review');
Route::post('/book/{organizationSlug}', [BookingController::class, 'store'])->middleware([EnsurePublicBookingAccess::class, 'throttle:10,1'])->name('booking.store');
Route::get('/book/{organizationSlug}/confirmation/{reference}', [BookingController::class, 'confirmation'])->name('booking.confirmation');
Route::get('/book/{organizationSlug}/slots', [BookingController::class, 'slots'])->middleware([EnsurePublicBookingAccess::class, 'throttle:60,1'])->name('booking.slots');
Route::get('/book/{organizationSlug}/verify/{reference}/{token}', [BookingController::class, 'verify'])->middleware('throttle:30,1')->name('booking.verify');
Route::post('/contact', ContactController::class)->middleware('throttle:contact')->name('contact.store');
Route::view('/demo/cafe', 'demo.cafe')->name('demo.cafe');
Route::get('/demo/{product}', \App\Http\Controllers\ProductDemoController::class)->where('product', 'fidelizacion|agenda|micrositio|menu|productos|smartlinks|resenas')->name('demo.product');
Route::post('/c/{slug}/contact', \App\Http\Controllers\ProductLeadController::class)->middleware('throttle:contact')->name('microsites.contact');

Route::get('/c/{slug}', PublicMicrositeController::class)->name('microsites.public');
Route::get('/m/{slug}', PublicMenuController::class)->name('menus.public');
Route::get('/m/{slug}/page/{page}', [MenuMediaController::class, 'publicImage'])->whereNumber('page')->name('menus.media.image');
Route::get('/m/{slug}/document', [MenuMediaController::class, 'publicPdf'])->name('menus.media.pdf');

Route::get('/legal/{organizationSlug}/{documentType}', [LegalController::class, 'organization'])->where('documentType', 'privacy|terms|payments|cancellations|cookies')->name('legal.organization');
Route::get('/{documentType}', [LegalController::class, 'global'])->where('documentType', 'privacy|terms|payments|cancellations|cookies')->name('legal.global');

require __DIR__.'/labor.php';

require __DIR__.'/labor-flow.php';

require __DIR__.'/labor-schedules.php';

require __DIR__.'/labor-journeys.php';

require __DIR__.'/labor-incidents.php';

require __DIR__.'/labor-offline.php';

require __DIR__.'/web-push.php';

require __DIR__.'/labor-navigation.php';

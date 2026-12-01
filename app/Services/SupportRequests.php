<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\SupportRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupportRequests
{
    public const ORIGINS = [
        'dashboard' => 'admin.dashboard', 'account' => 'admin.account', 'subscription' => 'admin.subscription',
        'appointments' => 'admin.appointments.index', 'loyalty' => 'admin.loyalty.index',
        'microsites' => 'admin.microsites.index', 'smart-links' => 'admin.smart-links.index', 'menus' => 'admin.menus.index',
        'welcome' => 'admin.welcome.show',
    ];

    public static function originForRoute(?string $route): string
    {
        foreach (['appointments' => ['appointments', 'services', 'staff'], 'loyalty' => ['loyalty'],
            'microsites' => ['microsites'], 'smart-links' => ['smart-links'], 'menus' => ['menus'],
            'subscription' => ['subscription', 'trial', 'client-checkout'], 'account' => ['account', 'my-business', 'members'],
            'welcome' => ['welcome']] as $origin => $modules) {
            foreach ($modules as $module) {
                if (str_starts_with($route ?? '', 'admin.'.$module)) {
                    return $origin;
                }
            }
        }

        return 'dashboard';
    }

    public function submit(Organization $organization, User $user, array $data, ?string $issuedToken): SupportRequest
    {
        try {
            return DB::transaction(function () use ($organization, $user, $data, $issuedToken) {
                Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
                $key = hash('sha256', strtolower($data['submission_token']));
                $existing = SupportRequest::where('organization_id', $organization->id)->where('user_id', $user->id)->where('submission_key', $key)->first();
                if ($existing) {
                    return $existing;
                }
                abort_unless($issuedToken && hash_equals($issuedToken, $data['submission_token']), 419, 'Actualiza el formulario antes de enviar.');
                $contract = $organization->currentSubscription()->with('plan')->first();
                $context = ['subscription_id' => $contract?->id, 'plan' => $contract?->plan?->name,
                    'status' => app(SubscriptionStatusService::class)->status($organization),
                    'solutions' => app(OnboardingProgressService::class)->contractedSolutions($organization)];
                $support = SupportRequest::create([
                    'folio' => (string) Str::ulid(), 'organization_id' => $organization->id, 'user_id' => $user->id,
                    'contact_email' => filter_var($user->email, FILTER_VALIDATE_EMAIL) ? $user->email : null,
                    'commercial_context' => $context, 'type' => $data['type'], 'area' => $data['area'],
                    'subject' => trim($data['subject']), 'description' => trim($data['description']),
                    'origin_path' => parse_url(route(self::ORIGINS[$data['origin'] ?? 'dashboard']), PHP_URL_PATH),
                    'submission_key' => $key, 'status' => 'open',
                ]);
                app(NotificationDispatcher::class)->supportRequestCreated($support);

                return $support;
            }, 3);
        } catch (QueryException) {
            // SQL exceptions can contain bindings, including the private description.
            Log::warning('support.persistence', ['result' => 'database_error']);
            throw ValidationException::withMessages(['support' => 'No pudimos guardar tu solicitud. Vuelve a intentarlo; si ya fue registrada, conservaremos el mismo folio.']);
        }
    }
}

<?php

namespace App\Billing;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

class ProviderScope
{
    private const CREDENTIAL_TYPES = [
        'sandbox' => 'test',
        'production' => 'production',
    ];

    public function attributes(): array
    {
        return ['provider' => 'mercadopago', 'provider_environment' => config('mercadopago.environment'),
            'provider_account_id' => filled(config('mercadopago.account_id')) ? (string) config('mercadopago.account_id') : null];
    }

    public function query(Relation|Builder $query): Relation|Builder
    {
        return $query->where($this->attributes());
    }

    public function assertModel(Model $model): void
    {
        foreach ($this->attributes() as $key => $value) {
            if ($value !== $model->$key) {
                throw new BillingFailure('provider_scope_mismatch');
            }
        }
    }

    public function ready(): void
    {
        $environment = $this->environment();
        if (! config('mercadopago.enabled')
            || ! preg_match('/\A[0-9]{1,100}\z/', (string) config('mercadopago.account_id'))) {
            throw new BillingFailure($environment.'_not_configured');
        }

        $token = config('mercadopago.access_token');
        $credentialType = config('mercadopago.credential_type');
        $tokenHasKnownShape = is_string($token)
            && preg_match($environment === 'sandbox' ? '/\A(?:TEST|APP_USR)-\S+\z/' : '/\AAPP_USR-\S+\z/', $token) === 1;
        if ($credentialType !== self::CREDENTIAL_TYPES[$environment] || ! $tokenHasKnownShape) {
            throw new BillingFailure($environment === 'sandbox' ? 'test_credentials_required' : 'production_credentials_required');
        }
    }

    public function checkout(): void
    {
        app(\App\Services\SitePolicy::class)->assertPaymentMutationAllowed();
        $this->ready();
        if (config('mercadopago.checkout_enabled') !== true) {
            throw new BillingFailure('checkout_disabled');
        }
    }

    public function organization(int $id): void
    {
        $this->ready();
        $environment = $this->environment();
        $organizationExists = Organization::query()->whereKey($id)->where('is_active', true)->exists();
        if (! $organizationExists) {
            throw new BillingFailure('organization_not_'.$environment);
        }

        if ($environment === 'sandbox') {
            $allowlist = array_map('strval', config('mercadopago.sandbox_organization_ids', []));
            if ($allowlist === [] || ! in_array((string) $id, $allowlist, true)) {
                throw new BillingFailure('organization_not_sandbox');
            }
        }
    }

    public function checkoutOrganization(int $id): void
    {
        $this->organization($id);
        if ($this->environment() === 'production'
            && Organization::query()->whereKey($id)->where('mercadopago_checkout_blocked', true)->exists()) {
            throw new BillingFailure('organization_checkout_blocked');
        }
    }

    public function account(array $resource): void
    {
        if ((string) ($resource['collector_id'] ?? '') !== (string) config('mercadopago.account_id')) {
            throw new BillingFailure('provider_account_mismatch');
        }
        $this->assertLiveMode($resource);
    }

    public function verifyAccount(BillingGateway $gateway): void
    {
        $this->ready();
        $account = $gateway->getAccount();
        if ((string) ($account['id'] ?? '') !== (string) config('mercadopago.account_id')) {
            throw new BillingFailure($this->environment() === 'sandbox' ? 'test_seller_required' : 'production_seller_required');
        }

        try {
            $this->assertLiveMode($account);
        } catch (BillingFailure) {
            throw new BillingFailure($this->environment() === 'sandbox' ? 'test_seller_required' : 'production_seller_required');
        }
    }

    public function expectedLiveMode(): bool
    {
        return $this->environment() === 'production';
    }

    public function assertLiveMode(array $resource): void
    {
        if (! array_key_exists('live_mode', $resource) || $resource['live_mode'] === null) {
            return;
        }
        if (! is_bool($resource['live_mode']) || $resource['live_mode'] !== $this->expectedLiveMode()) {
            throw new BillingFailure($this->environment() === 'sandbox' ? 'live_resource_rejected' : 'production_resource_required');
        }
    }

    private function environment(): string
    {
        $environment = config('mercadopago.environment');
        if (! is_string($environment) || ! array_key_exists($environment, self::CREDENTIAL_TYPES)) {
            throw new BillingFailure('invalid_provider_environment');
        }

        return $environment;
    }
}

<?php
namespace App\Services;

final class SitePolicy
{
    public const DEMO_HOSTS = ['efra.biz', 'www.efra.biz', 'acerca.efra.biz'];

    public function valid(): bool
    {
        $mode = config('acerca.site_mode');
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if (!in_array($mode, ['production', 'demo'], true) || $host === '') return false;
        if (in_array($host, self::DEMO_HOSTS, true)) return $mode === 'demo';
        if (in_array($host, ['acerca.mx', 'www.acerca.mx'], true)) return $mode === 'production';
        if (app()->environment('testing')) return true;
        return in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && app()->environment(['local', 'testing']);
    }

    public function demo(): bool { return $this->valid() && config('acerca.site_mode') === 'demo'; }
    public function commercialRegistrationAllowed(): bool { return $this->valid() && (!$this->demo() || config('acerca.demo.allow_public_registration') === true); }
    public function realPaymentsAllowed(): bool { return $this->valid() && !$this->demo(); }

    public function assertPaymentMutationAllowed(): void
    {
        if (!$this->valid() || ($this->demo() && (
            config('acerca.demo.allow_payment_tests') !== true
            || config('mercadopago.environment') !== 'sandbox'
            || config('mercadopago.credential_type') !== 'test'
            || preg_match('/\ATEST-\S+\z/', (string) config('mercadopago.access_token')) !== 1
        ))) throw new \App\Billing\BillingFailure('site_payment_policy_denied');
    }
}

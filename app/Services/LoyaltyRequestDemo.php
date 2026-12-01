<?php

namespace App\Services;

use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LoyaltyRequestDemo
{
    public function customers(User $actor, int $organizationId): Collection
    {
        if (! app()->environment('local') || ! config('loyalty.demo_requests.enabled')) {
            return collect();
        }
        $connection = DB::connection();
        $config = $connection->getConfig();
        if ($connection->getDriverName() !== 'pgsql' || ($config['database'] ?? '') !== 'acerca_loyalty_dev'
            || ($config['username'] ?? '') !== 'acerca_loyalty_dev'
            || ($config['host'] ?? '') !== '127.0.0.1' || (string) ($config['port'] ?? '') !== '5432'
            || ! empty($config['url']) || ! empty($config['read']) || ! empty($config['write'])) {
            return collect();
        }
        $identity = $connection->selectOne('SELECT current_database() AS db, current_user AS role, inet_server_addr() AS host, inet_server_port() AS port');
        if ($identity->db !== 'acerca_loyalty_dev' || $identity->role !== 'acerca_loyalty_dev'
            || $identity->host !== '127.0.0.1' || $identity->port !== 5432) {
            return collect();
        }
        $ids = [];
        foreach (explode(',', (string) config('loyalty.demo_requests.customers')) as $pair) {
            if (preg_match('/\A([1-9][0-9]*):([1-9][0-9]*)\z/', trim($pair), $match) && (int) $match[1] === $organizationId) {
                $ids[] = (int) $match[2];
            }
        }
        if (! $ids) {
            return collect();
        }
        $actor = User::find($actor->id);
        $organization = Organization::find($organizationId);
        if (! $organization || ! $actor?->is_active || $actor->activation_pending || $actor->isCommercialExecutive()) {
            return collect();
        }
        $context = app(OrganizationContext::class);
        if ($context->restricted() && ($context->id() !== $organizationId || $context->user?->id !== $actor->id)) {
            return collect();
        }
        $previous = get_object_vars($context);
        try {
            $membership = $actor->organizations()->whereKey($organizationId)->wherePivot('is_active', true)->first();
            $context->enabled = true;
            $context->commercialAccess = false;
            $context->organization = $organization;
            $context->user = $actor;
            $context->role = $membership?->pivot->role;
            if (! Gate::forUser($actor)->allows('create', LoyaltyVisit::class)
                || ! app(ContractedModules::class)->allows($actor, 'loyalty')) {
                return collect();
            }

            return LoyaltyCustomer::where('organization_id', $organizationId)->whereIn('id', $ids)
                ->where('is_active', true)->where('name', 'like', 'Consumidor ficticio %')
                ->where('phone_normalized', 'like', '000%')->orderBy('name')->get();
        } finally {
            foreach ($previous as $key => $value) {
                $context->$key = $value;
            }
        }
    }
}

<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class ClientTimelineService
{
    public function forOrganization(Organization $organization)
    {
        // Internal only. Every source is explicitly bound to this organization; no raw tokens or hashes.
        $events = DB::table('organizations')->where('id', $organization->id)->selectRaw("id, created_at AS occurred_at, 'created' AS kind, name AS detail");
        $sources = [
            ['account_activations', 'created_at', 'invitation', 'NULL'], ['account_activations', 'used_at', 'activated', 'NULL'],
            ['subscriptions', 'created_at', 'subscription', 'status'], ['subscription_state_changes', 'created_at', 'state', "CASE WHEN metadata IS NULL THEN to_status || ' · Historial legado incompleto' ELSE to_status END"],
            ['charges', 'created_at', 'charge', 'concept'], ['payments', 'paid_at', 'payment', 'concept'],
            ['charge_adjustments', 'created_at', 'condonation', 'reason'],
            ['appointments', 'updated_at', 'appointment', 'customer_name'], ['leads', 'created_at', 'lead', 'name'],
        ];
        if (auth()->user()?->isCommercialExecutive()) {
            $sources = array_filter($sources, fn ($source) => ! in_array($source[0], ['appointments', 'leads'], true));
        }
        foreach ($sources as [$table, $date, $kind, $detail]) {
            $events->unionAll(DB::table($table)->where('organization_id', $organization->id)->whereNotNull($date)->selectRaw("id, $date AS occurred_at, '$kind' AS kind, $detail AS detail"));
        }
        $events->unionAll(DB::table('organization_user')->join('users', 'users.id', '=', 'organization_user.user_id')->where('organization_user.organization_id', $organization->id)
            ->selectRaw("users.id, organization_user.created_at AS occurred_at, 'member' AS kind, users.name AS detail"));

        return DB::query()->fromSub($events, 'timeline')->orderByDesc('occurred_at')->orderBy('kind')->orderByDesc('id')->paginate(20, ['*'], 'timeline_page')->withQueryString()->fragment('client-timeline');
    }
}

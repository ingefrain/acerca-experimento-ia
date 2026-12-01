<?php

namespace App\Services;

use App\Models\User;

class CommercialAccess
{
    public const ACTIONS = [
        'admin.cards.qr', 'admin.cards.index', 'admin.cards.show', 'admin.cards.preview', 'admin.cards.assign',
        'admin.dashboard', 'admin.account', 'admin.privacy.show',
        'admin.clients.index', 'admin.clients.create', 'admin.clients.store', 'admin.clients.activation-delivery',
        'admin.organizations.index', 'admin.organizations.create', 'admin.organizations.store', 'admin.organizations.show',
        'admin.members.index', 'admin.members.store', 'admin.members.activation',
        'admin.subscriptions.store', 'admin.subscriptions.trial-offer', 'admin.billing.index', 'admin.charges.store',
        'admin.operations.search', 'admin.operations.followups',
    ];

    public static function allows(User $user, string $action): bool
    {
        return $user->is_active && ! $user->activation_pending
            && ($user->is_super_admin || ($user->isCommercialExecutive() && in_array($action, self::ACTIONS, true)));
    }
}

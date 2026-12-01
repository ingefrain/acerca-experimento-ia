<?php

namespace App\Policies;

use App\Models\Menu;
use App\Models\User;
use App\Tenancy\OrganizationContext;
use Illuminate\Database\Eloquent\Model;

class MenuPolicy extends TenantResourcePolicy
{
    public function delete(User $user, Model $menu): bool
    {
        return $menu instanceof Menu && $this->update($user, $menu)
            && app(OrganizationContext::class)->role === 'organization_admin';
    }
}

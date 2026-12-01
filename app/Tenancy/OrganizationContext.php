<?php

namespace App\Tenancy;

use App\Models\Organization;
use App\Models\User;

class OrganizationContext
{
    public bool $enabled = false;

    public bool $commercialAccess = false;

    public ?Organization $organization = null;

    public ?User $user = null;

    public ?string $role = null;

    public function restricted(): bool
    {
        return $this->enabled && ! $this->user?->is_super_admin && ! $this->commercialAccess;
    }

    public function id(): ?int
    {
        return $this->organization?->id;
    }

    public function clear(): void
    {
        $this->enabled = false;
        $this->commercialAccess = false;
        $this->organization = null;
        $this->user = null;
        $this->role = null;
    }
}

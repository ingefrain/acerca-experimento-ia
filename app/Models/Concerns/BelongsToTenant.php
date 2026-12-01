<?php

namespace App\Models\Concerns;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuMediaPage;
use App\Models\MenuMediaVersion;
use App\Models\MicrositeLink;
use App\Models\Organization;
use App\Tenancy\OrganizationContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            $context = app(OrganizationContext::class);
            if (! $context->restricted()) {
                return;
            }
            $model = $query->getModel();
            if ($context->id() === null) {
                $query->whereRaw('1 = 0');

                return;
            }
            $relation = match (true) {
                $model instanceof MenuItem => 'category.menu',
                $model instanceof MenuCategory => 'menu',
                $model instanceof MenuMediaVersion => 'menu',
                $model instanceof MenuMediaPage => 'version.menu',
                $model instanceof MicrositeLink => 'microsite',
                default => null,
            };
            if ($relation) {
                $query->whereHas($relation, fn ($parent) => $parent->where('organization_id', $context->id()));
            } else {
                $query->where($model->qualifyColumn($model instanceof Organization ? 'id' : 'organization_id'), $context->id());
            }
        });
        static::saving(function ($model) {
            $context = app(OrganizationContext::class);
            if ($context->enabled && $model->exists && $model->isDirty('organization_id')) {
                throw ValidationException::withMessages(['organization_id' => 'No se puede trasladar un recurso existente a otra organización.']);
            }
            if (! $context->restricted() || $model instanceof Organization || in_array($model::class, [MenuItem::class, MenuCategory::class, MenuMediaVersion::class, MenuMediaPage::class, MicrositeLink::class], true)) {
                return;
            }
            abort_unless($context->id() && (int) $model->organization_id === $context->id(), 403, 'Organización no autorizada.');
        });
    }
}

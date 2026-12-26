<?php

namespace App\Core\Tenancy;

use App\Models\Institution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Apply to every model whose table has an institution_id column.
 *
 * - Adds the TenantScope global scope (reads limited to the current tenant).
 * - Fills institution_id automatically on create.
 * - Refuses to create or move a record into another tenant.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model) {
            $context = app(TenantContext::class);

            if ($context->check()) {
                if ($model->getAttribute('institution_id') !== null
                    && (int) $model->getAttribute('institution_id') !== $context->id()) {
                    throw new MissingTenantContext('Refusing to create a record for a different institution.');
                }

                $model->setAttribute('institution_id', $context->id());

                return;
            }

            if ($model->getAttribute('institution_id') === null) {
                throw new MissingTenantContext;
            }

            if (! $context->isBypassed()) {
                throw new MissingTenantContext;
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('institution_id') && ! app(TenantContext::class)->isBypassed()) {
                throw new MissingTenantContext('The institution of a record cannot be changed.');
            }
        });
    }

    public function initializeBelongsToTenant(): void
    {
        $this->mergeGuarded(['institution_id']);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }
}

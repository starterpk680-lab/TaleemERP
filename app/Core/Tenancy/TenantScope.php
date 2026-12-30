<?php

namespace App\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->check()) {
            $builder->where($model->qualifyColumn('institution_id'), $context->id());

            return;
        }

        if ($context->isBypassed()) {
            return;
        }

        // Fail closed: no tenant and no explicit platform mode → no rows.
        $builder->whereRaw('1 = 0');
    }
}

<?php

namespace App\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * For branch-level tables (classes, periods, employees…): reads are limited
 * to the active branch when one is set, and new records go to that branch.
 * Use ->withoutGlobalScope('branch') for deliberate cross-branch views.
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $builder) {
            $branchId = app(BranchContext::class)->id();
            if ($branchId !== null) {
                $builder->where($builder->getModel()->qualifyColumn('branch_id'), $branchId);
            }
        });

        static::creating(function (Model $model) {
            if ($model->getAttribute('branch_id') === null) {
                $model->setAttribute('branch_id', app(BranchContext::class)->id());
            }
        });
    }
}

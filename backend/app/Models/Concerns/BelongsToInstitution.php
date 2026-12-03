<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToInstitution
{
    public static function bootBelongsToInstitution(): void
    {
        static::addGlobalScope('institution', function (Builder $builder) {
            if (app()->bound('current_institution_id')) {
                $institutionId = app('current_institution_id');
                if ($institutionId !== null) {
                    $builder->where($builder->getModel()->getTable().'.institution_id', $institutionId);
                }
            }
        });

        static::creating(function (Model $model) {
            if (empty($model->institution_id) && app()->bound('current_institution_id')) {
                $model->institution_id = app('current_institution_id');
            }
        });
    }
}

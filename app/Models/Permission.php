<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $module
 * @property string $label
 * @property string $scope
 */
class Permission extends Model
{
    protected $fillable = ['name', 'module', 'label', 'scope'];
}

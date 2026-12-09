<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only audit trail stored on the "logs" connection.
 *
 * @property int $id
 * @property int|null $institution_id
 * @property int|null $user_id
 * @property string $action
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $connection = 'logs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function scopeForInstitution(Builder $query, int $institutionId): Builder
    {
        return $query->where('institution_id', $institutionId);
    }

    /** Audit rows can never be edited or deleted through the application. */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            return false;
        }

        return parent::save($options);
    }

    public function delete(): ?bool
    {
        return false;
    }
}

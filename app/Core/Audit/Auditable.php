<?php

namespace App\Core\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Records create/update/delete/restore of a model in the audit log with
 * old and new values. Sensitive columns are excluded via $auditExclude.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model) {
            app(AuditLogger::class)->log('created', $model, null, null, $model->auditPayload($model->getAttributes()));
        });

        static::updated(function (Model $model) {
            $changes = $model->auditPayload($model->getChanges());
            unset($changes['updated_at']);

            if ($changes === []) {
                return;
            }

            $old = array_intersect_key($model->auditPayload($model->getOriginal()), $changes);
            app(AuditLogger::class)->log('updated', $model, null, $old, $changes);
        });

        static::deleted(function (Model $model) {
            app(AuditLogger::class)->log('deleted', $model);
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(function (Model $model) {
                app(AuditLogger::class)->log('restored', $model);
            });
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function auditPayload(array $values): array
    {
        $exclude = array_merge(
            ['password', 'remember_token', 'created_at', 'updated_at'],
            property_exists($this, 'auditExclude') ? $this->auditExclude : [],
            $this->getHidden(),
        );

        $values = array_diff_key($values, array_flip($exclude));

        return array_map(
            fn ($v) => is_string($v) && mb_strlen($v) > 500 ? mb_substr($v, 0, 500).'…' : $v,
            $values,
        );
    }
}

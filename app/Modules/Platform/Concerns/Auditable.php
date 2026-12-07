<?php

namespace App\Modules\Platform\Concerns;

use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Database\Eloquent\Model;

/**
 * Records created, updated and deleted events for a model in the audit log.
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            app(RecordAuditEvent::class)->handle(static::auditName($model).'.created', $model, [], $model->getAttributes());
        });

        static::updated(function (Model $model): void {
            $changes = $model->getChanges();
            unset($changes['updated_at']);

            if ($changes === []) {
                return;
            }

            $before = array_intersect_key($model->getOriginal(), $changes);

            app(RecordAuditEvent::class)->handle(static::auditName($model).'.updated', $model, $before, $changes);
        });

        static::deleted(function (Model $model): void {
            app(RecordAuditEvent::class)->handle(static::auditName($model).'.deleted', $model, $model->getOriginal(), []);
        });
    }

    protected static function auditName(Model $model): string
    {
        return str($model->getTable())->singular()->toString();
    }
}

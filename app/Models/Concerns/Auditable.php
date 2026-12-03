<?php

namespace App\Models\Concerns;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;


trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model) {
            if ($model->shouldAudit('created')) {
                app(AuditLogger::class)->log('created', $model, [], $model->auditValues($model->getAttributes()));
            }
        });

        static::updated(function (Model $model) {
            if (! $model->shouldAudit('updated')) {
                return;
            }
            // Только изменившиеся поля
            $new = $model->auditValues($model->getChanges());
            if ($new === []) {
                return;
            }
            $old = Arr::only($model->getRawOriginal(), array_keys($new));
            app(AuditLogger::class)->log('updated', $model, $old, $new);
        });

        static::deleted(function (Model $model) {
            if ($model->shouldAudit('deleted')) {
                app(AuditLogger::class)->log('deleted', $model, $model->auditValues($model->getAttributes()), []);
            }
        });
    }

    public function shouldAudit(string $event): bool
    {
        return in_array($event, $this->auditEvents(), true);
    }

    /** Какие события журналировать. Модель может переопределить. */
    public function auditEvents(): array
    {
        return ['created', 'updated', 'deleted'];
    }

    public function auditValues(array $values): array
    {
        return Arr::except($values, ['password', 'remember_token', 'token_hash', 'created_at', 'updated_at']);
    }
}

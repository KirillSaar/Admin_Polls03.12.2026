<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'user_login', 'ip', 'action', 'entity_type', 'entity_id',
        'old_values', 'new_values', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Записи журнала нельзя изменять.');
        });
        static::deleting(function () {
            throw new LogicException('Записи журнала нельзя удалять.');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public const ACTIONS = [
        'created' => 'Создание',
        'updated' => 'Изменение',
        'deleted' => 'Удаление',
    ];
}

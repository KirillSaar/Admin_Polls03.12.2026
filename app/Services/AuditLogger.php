<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{

    public function log(string $action, Model $model, array $old, array $new): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        AuditLog::create([
            'user_id' => $user->id,
            'user_login' => $user->login,
            'ip' => request()?->ip(),
            'action' => $action,
            'entity_type' => class_basename($model),
            'entity_id' => $model->getKey(),
            'old_values' => $old === [] ? null : $old,
            'new_values' => $new === [] ? null : $new,
            'created_at' => now(),
        ]);
    }
}

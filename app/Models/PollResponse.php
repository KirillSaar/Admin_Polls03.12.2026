<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PollResponse extends Model
{
    use Auditable;

    protected $table = 'responses';

    protected $fillable = [
        'poll_id', 'short_link_id', 'ip', 'user_agent',
        'started_at', 'submitted_at', 'duration_seconds', 'is_suspicious',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'duration_seconds' => 'integer',
            'is_suspicious' => 'boolean',
            'is_excluded' => 'boolean',
        ];
    }

    public function auditEvents(): array
    {
        return ['updated'];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class)->withTrashed();
    }

    public function shortLink(): BelongsTo
    {
        return $this->belongsTo(ShortLink::class)->withTrashed();
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class, 'response_id')->orderBy('id');
    }

    public function durationFormatted(): string
    {
        return sprintf('%02d:%02d', intdiv($this->duration_seconds, 60), $this->duration_seconds % 60);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShortLink extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['name', 'max_responses', 'expires_at'];

    protected $attributes = ['is_active' => true, 'visits_count' => 0, 'responses_count' => 0];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
            'max_responses' => 'integer',
            'visits_count' => 'integer',
            'responses_count' => 'integer',
        ];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class)->withTrashed();
    }

    public function url(): string
    {
        return url('/'.$this->code);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isLimitReached(): bool
    {
        return $this->max_responses !== null && $this->responses_count >= $this->max_responses;
    }

    public function remaining(): ?int
    {
        return $this->max_responses === null ? null : max(0, $this->max_responses - $this->responses_count);
    }

    public function conversion(): string
    {
        if ($this->visits_count === 0) {
            return '—';
        }

        return number_format($this->responses_count / $this->visits_count * 100, 1, ',', '').' %';
    }

    public function statusLabel(): string
    {
        return match (true) {
            ! $this->is_active => 'неактивна',
            $this->isExpired() => 'истёк срок',
            $this->isLimitReached() => 'лимит исчерпан',
            default => 'активна',
        };
    }
}

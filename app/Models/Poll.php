<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Poll extends Model
{
    use Auditable, SoftDeletes;

    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const CLOSED = 'closed';

    public const STATUSES = [
        self::DRAFT => 'Черновик',
        self::PUBLISHED => 'Опубликован',
        self::CLOSED => 'Закрыт',
    ];

    public const EDIT_FULL = 'full';        
    public const EDIT_LOCKED = 'locked';     
    public const EDIT_ANSWERED = 'answered';

    protected $fillable = ['title', 'description', 'category_id', 'starts_at', 'ends_at'];

    protected $attributes = ['status' => self::DRAFT];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position')->orderBy('id');
    }

    public function shortLinks(): HasMany
    {
        return $this->hasMany(ShortLink::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(PollResponse::class);
    }

    public function hasResponses(): bool
    {
        return $this->responses()->exists();
    }

    public function editMode(): string
    {
        if ($this->hasResponses()) {
            return self::EDIT_ANSWERED;
        }

        return $this->status === self::DRAFT ? self::EDIT_FULL : self::EDIT_LOCKED;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function hasStarted(Carbon $now): bool
    {
        return $this->starts_at === null || $this->starts_at->lte($now);
    }

    public function hasEnded(Carbon $now): bool
    {
        return $this->ends_at !== null && $this->ends_at->lte($now);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    use Auditable;

    public const SINGLE = 'single';
    public const MULTIPLE = 'multiple';
    public const SCALE = 'scale';
    public const TEXT = 'text';

    public const TYPES = [
        self::SINGLE => 'Один вариант',
        self::MULTIPLE => 'Несколько вариантов',
        self::SCALE => 'Шкала',
        self::TEXT => 'Свободный ответ',
    ];

    protected $fillable = ['type', 'text', 'is_required', 'position', 'min_choices', 'max_choices', 'scale_max'];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'position' => 'integer',
            'min_choices' => 'integer',
            'max_choices' => 'integer',
            'scale_max' => 'integer',
        ];
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('position')->orderBy('id');
    }

    public function hasOptions(): bool
    {
        return in_array($this->type, [self::SINGLE, self::MULTIPLE], true);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function toFormArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'text' => $this->text,
            'is_required' => $this->is_required,
            'min_choices' => $this->min_choices,
            'max_choices' => $this->max_choices,
            'scale_max' => $this->scale_max,
            'options' => $this->options->map(fn (QuestionOption $o) => ['id' => $o->id, 'text' => $o->text])->all(),
        ];
    }
}

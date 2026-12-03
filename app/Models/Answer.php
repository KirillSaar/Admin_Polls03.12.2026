<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Answer extends Model
{
    public $timestamps = false;

    protected $fillable = ['question_id', 'question_text', 'value_int', 'value_text'];

    protected function casts(): array
    {
        return ['value_int' => 'integer'];
    }

    public function response(): BelongsTo
    {
        return $this->belongsTo(PollResponse::class, 'response_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(AnswerOption::class)->orderBy('id');
    }

    public function displayValue(): string
    {
        if ($this->value_int !== null) {
            return (string) $this->value_int;
        }
        if ($this->value_text !== null) {
            return $this->value_text;
        }

        return $this->options->pluck('option_text')->implode(' | ');
    }
}

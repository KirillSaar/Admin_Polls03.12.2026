<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use Auditable;

    protected $fillable = ['title'];

    protected function title(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => [
                'title' => trim($value),
                'title_key' => self::normalize($value),
            ],
        );
    }

    public static function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }
}

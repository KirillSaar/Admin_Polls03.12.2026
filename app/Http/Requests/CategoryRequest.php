<?php

namespace App\Http\Requests;

use App\Models\Category;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category
            ? $this->user()->can('update', $category)
            : $this->user()->can('create', Category::class);
    }

    public function rules(): array
    {
        $ignoreId = $this->route('category')?->id;

        return [
            'title' => [
                'required', 'string', 'min:3', 'max:255',
                function (string $attribute, mixed $value, Closure $fail) use ($ignoreId) {
                    $exists = Category::where('title_key', Category::normalize((string) $value))
                        ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                        ->exists();
                    if ($exists) {
                        $fail('Категория с таким заголовком уже существует.');
                    }
                },
            ],
        ];
    }
}

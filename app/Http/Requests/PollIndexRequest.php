<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PollIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:draft,published,closed'],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'in:created_at,responses_count'],
            'direction' => ['nullable', 'in:asc,desc'],
        ];
    }
}

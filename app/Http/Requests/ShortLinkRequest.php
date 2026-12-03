<?php

namespace App\Http\Requests;

use App\Support\Tz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ShortLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageLinks', $this->route('poll'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:64'],
            'max_responses' => ['nullable', 'integer', 'min:1', 'max:4000000000'],
            'expires_at' => ['nullable', 'date'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $value = $this->input('expires_at');
                if ($value && strtotime($value) !== false && Tz::toUtc($value)->isPast()) {
                    $validator->errors()->add('expires_at', 'Срок действия должен быть в будущем.');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'название', 'max_responses' => 'лимит прохождений', 'expires_at' => 'срок действия'];
    }
}

<?php

namespace App\Http\Requests;

use App\Models\ApiToken;
use Illuminate\Foundation\Http\FormRequest;

class ApiTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ApiToken::class);
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:64']];
    }

    public function attributes(): array
    {
        return ['name' => 'название'];
    }
}

<?php

namespace App\Http\Requests;

use App\Models\Poll;
use App\Services\QuestionRules;
use App\Support\Tz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PollRequest extends FormRequest
{
    public function authorize(): bool
    {
        $poll = $this->route('poll');

        return $poll
            ? $this->user()->can('update', $poll)
            : $this->user()->can('create', Poll::class);
    }

    protected function prepareForValidation(): void
    {
        $questions = $this->input('questions');
        if (! is_array($questions)) {
            return;
        }

        $questions = array_values(array_map(function ($q) {
            if (! is_array($q)) {
                return $q;
            }
            $q['is_required'] = array_key_exists('is_required', $q) ? $q['is_required'] : true;
            $q['options'] = is_array($q['options'] ?? null) ? array_values($q['options']) : [];

            return $q;
        }, $questions));

        $this->merge(['questions' => $questions]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*' => ['array'],
            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.type' => ['required', 'in:single,multiple,scale,text'],
            'questions.*.text' => ['required', 'string', 'min:3', 'max:255'],
            'questions.*.is_required' => ['boolean'],
            'questions.*.min_choices' => ['nullable', 'integer', 'min:1', 'max:6'],
            'questions.*.max_choices' => ['nullable', 'integer', 'min:1', 'max:6'],
            'questions.*.scale_max' => ['nullable', 'integer', 'in:5,10'],
            'questions.*.options' => ['array'],
            'questions.*.options.*' => ['array'],
            'questions.*.options.*.id' => ['nullable', 'integer'],
            'questions.*.options.*.text' => ['required', 'string', 'max:128'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $start = $this->input('starts_at');
                $end = $this->input('ends_at');
                if ($start && $end && strtotime($start) !== false && strtotime($end) !== false
                    && Tz::toUtc($end)->lte(Tz::toUtc($start))) {
                    $validator->errors()->add('ends_at', 'Окончание должно быть позже начала.');
                }

                foreach (QuestionRules::errors($this->input('questions')) as $key => $message) {
                    if (! $validator->errors()->has($key)) {
                        $validator->errors()->add($key, $message);
                    }
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'заголовок',
            'description' => 'описание',
            'category_id' => 'категория',
            'starts_at' => 'начало',
            'ends_at' => 'окончание',
            'questions' => 'вопросы',
            'questions.*.type' => 'тип',
            'questions.*.text' => 'текст вопроса',
            'questions.*.min_choices' => 'min',
            'questions.*.max_choices' => 'max',
            'questions.*.scale_max' => 'N',
            'questions.*.options.*.text' => 'вариант ответа',
        ];
    }
}

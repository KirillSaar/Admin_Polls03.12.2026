<?php

namespace App\Services;


class QuestionRules
{
    public static function errors(mixed $questions): array
    {
        if (! is_array($questions) || $questions === []) {
            return ['questions' => 'Добавьте хотя бы один вопрос.'];
        }

        $errors = [];
        foreach (array_values($questions) as $i => $q) {
            if (! is_array($q)) {
                $errors["questions.$i"] = 'Некорректные данные вопроса.';

                continue;
            }

            $type = $q['type'] ?? null;
            $options = is_array($q['options'] ?? null) ? array_values($q['options']) : [];
            $count = count($options);

            if (in_array($type, ['single', 'multiple'], true)) {
                if ($count < 2 || $count > 6) {
                    $errors["questions.$i.options"] = 'Нужно от 2 до 6 вариантов ответа.';
                }

                $seen = [];
                foreach ($options as $j => $option) {
                    $text = is_array($option) ? ($option['text'] ?? null) : null;
                    if (! is_string($text) || trim($text) === '') {
                        continue;
                    }
                    $key = mb_strtolower(trim($text));
                    if (isset($seen[$key])) {
                        $errors["questions.$i.options.$j.text"] = 'Такой вариант уже есть в этом вопросе.';
                    }
                    $seen[$key] = true;
                }

                if ($type === 'multiple') {
                    $min = filter_var($q['min_choices'] ?? null, FILTER_VALIDATE_INT);
                    $max = filter_var($q['max_choices'] ?? null, FILTER_VALIDATE_INT);
                    if ($min === false) {
                        $errors["questions.$i.min_choices"] = 'Укажите минимальное количество выбранных вариантов.';
                    }
                    if ($max === false) {
                        $errors["questions.$i.max_choices"] = 'Укажите максимальное количество выбранных вариантов.';
                    }
                    if ($min !== false && $max !== false && ! (1 <= $min && $min <= $max && $max <= $count)) {
                        $errors["questions.$i.max_choices"] = 'Должно выполняться 1 ≤ min ≤ max ≤ количество вариантов.';
                    }
                }
            } elseif (in_array($type, ['scale', 'text'], true)) {
                if ($count > 0) {
                    $errors["questions.$i.options"] = 'Для этого типа вопроса варианты ответа не задаются.';
                }
                if ($type === 'scale') {
                    $n = filter_var($q['scale_max'] ?? null, FILTER_VALIDATE_INT);
                    if (! in_array($n, [5, 10], true)) {
                        $errors["questions.$i.scale_max"] = 'N должно быть 5 или 10.';
                    }
                }
            }
        }

        return $errors;
    }
}

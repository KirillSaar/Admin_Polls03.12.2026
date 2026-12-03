<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\ShortLink;
use App\Support\Tz;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

class ShortLinkService
{
    public function __construct(private ShortCodeGenerator $generator) {}


    public function create(Poll $poll, array $data): ShortLink
    {
        $attempts = config('polls.code_attempts');

        for ($i = 0; $i < $attempts; $i++) {
            $link = new ShortLink([
                'name' => $data['name'],
                'max_responses' => $data['max_responses'] ?? null,
                'expires_at' => Tz::toUtc($data['expires_at'] ?? null),
            ]);
            $link->poll_id = $poll->id;
            $link->code = $this->generator->generate();

            try {
                $link->save();

                return $link;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new RuntimeException('Не удалось сгенерировать уникальный код ссылки, попробуйте ещё раз.');
    }

    public function toggle(ShortLink $link): ShortLink
    {
        $link->is_active = ! $link->is_active;
        $link->save();

        return $link;
    }
}

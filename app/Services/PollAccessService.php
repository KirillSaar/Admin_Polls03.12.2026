<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\ShortLink;
use App\Support\Tz;
use Illuminate\Http\Request;


class PollAccessService
{
    /** @return array{0: ShortLink, 1: Poll} */
    public function resolve(string $code): array
    {
        $link = ShortLink::withTrashed()->where('code', $code)->first();
        $poll = $link ? Poll::withTrashed()->find($link->poll_id) : null;

        if ($link === null || $poll === null || $poll->status === Poll::DRAFT) {
            abort(404);
        }

        if ($link->trashed() || $poll->trashed()) {
            $this->deny(410, 'Опрос больше не доступен');
        }

        if (! $link->is_active || $link->isExpired()) {
            $this->deny(403, 'Ссылка недействительна');
        }

        $now = now();
        if ($poll->status === Poll::CLOSED || ! $poll->hasStarted($now) || $poll->hasEnded($now)) {
            $details = null;
            if ($poll->status !== Poll::CLOSED && ! $poll->hasStarted($now)) {
                $details = 'Опрос начнётся '.Tz::display($poll->starts_at).' ('.Tz::zone().')';
            }
            $this->deny(403, 'Опрос не проводится', $details);
        }

        if ($link->isLimitReached()) {
            $this->deny(403, 'Лимит прохождений исчерпан');
        }

        return [$link, $poll];
    }

    public function completedByBrowser(Request $request, ShortLink $link): bool
    {
        return $request->cookie(self::doneCookie($link)) === '1';
    }

    public static function doneCookie(ShortLink $link): string
    {
        return 'poll_done_'.$link->id;
    }

    public static function seenCookie(ShortLink $link): string
    {
        return 'poll_seen_'.$link->id;
    }

    private function deny(int $status, string $title, ?string $details = null): never
    {
        abort(response()->view('public.message', [
            'title' => $title,
            'details' => $details,
        ], $status));
    }
}

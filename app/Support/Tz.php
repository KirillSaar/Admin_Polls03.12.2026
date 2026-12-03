<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class Tz
{
    public static function zone(): string
    {
        return config('polls.timezone');
    }

    public static function toUtc(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, self::zone())->utc();
    }

    public static function dayStartUtc(string $date): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $date, self::zone())->startOfDay()->utc();
    }

    public static function dayEndUtc(string $date): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $date, self::zone())->endOfDay()->utc();
    }

    public static function display(?\DateTimeInterface $value, string $format = 'd.m.Y H:i'): string
    {
        if ($value === null) {
            return '—';
        }

        return Carbon::instance($value)->copy()->setTimezone(self::zone())->format($format);
    }

    public static function input(?\DateTimeInterface $value): ?string
    {
        return $value ? self::display($value, 'Y-m-d\TH:i') : null;
    }
}

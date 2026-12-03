<?php

namespace App\Services;

use App\Support\Tz;
use Illuminate\Contracts\Database\Query\Builder;


class ResponseFilter
{
    public static function apply(Builder $query, array $filters, string $table = 'responses'): Builder
    {
        if (! empty($filters['link_id'])) {
            $query->where("$table.short_link_id", (int) $filters['link_id']);
        }
        if (! empty($filters['date_from'])) {
            $query->where("$table.submitted_at", '>=', Tz::dayStartUtc($filters['date_from']));
        }
        if (! empty($filters['date_to'])) {
            $query->where("$table.submitted_at", '<=', Tz::dayEndUtc($filters['date_to']));
        }
        if (! empty($filters['suspicious'])) {
            $query->where("$table.is_suspicious", true);
        }

        return $query;
    }
}

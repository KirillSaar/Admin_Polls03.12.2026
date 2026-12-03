<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResponseFilterRequest;
use App\Models\Poll;
use App\Services\StatsService;
use Illuminate\Http\JsonResponse;

class PollStatsController extends Controller
{
    public function show(ResponseFilterRequest $request, int $poll, StatsService $stats): JsonResponse
    {
        $model = Poll::find($poll);
        if ($model === null) {
            return response()->json(['message' => 'Опрос не найден.'], 404);
        }

        $filters = $request->safe()->only(['link_id', 'date_from', 'date_to']);

        return response()->json($stats->toApi($model, $filters));
    }
}

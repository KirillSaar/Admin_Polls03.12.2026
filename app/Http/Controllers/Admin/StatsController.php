<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResponseFilterRequest;
use App\Models\Poll;
use App\Services\StatsService;
use Illuminate\View\View;

class StatsController extends Controller
{
    public function show(ResponseFilterRequest $request, Poll $poll, StatsService $stats): View
    {
        $this->authorize('view', $poll);
        $filters = $request->safe()->only(['link_id', 'date_from', 'date_to']);

        return view('admin.stats.show', [
            'poll' => $poll,
            'stats' => $stats->build($poll, $filters),
            'links' => $poll->shortLinks()->withTrashed()->orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }
}

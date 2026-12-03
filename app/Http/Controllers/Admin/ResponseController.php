<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResponseFilterRequest;
use App\Models\Poll;
use App\Models\PollResponse;
use App\Services\CsvExporter;
use App\Services\ResponseFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResponseController extends Controller
{
    public function index(ResponseFilterRequest $request, Poll $poll): View
    {
        $this->authorize('view', $poll);
        $filters = $request->validated();

        $query = PollResponse::query()->where('poll_id', $poll->id);
        ResponseFilter::apply($query, $filters);

        $responses = $query
            ->with(['shortLink', 'answers.options'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $links = $poll->shortLinks()->withTrashed()->orderBy('name')->get();

        return view('admin.responses.index', compact('poll', 'responses', 'links', 'filters'));
    }

    public function export(ResponseFilterRequest $request, Poll $poll, CsvExporter $exporter): StreamedResponse
    {
        $this->authorize('export', $poll);

        return $exporter->export($poll, $request->validated());
    }

    public function toggleExclude(PollResponse $response): RedirectResponse
    {
        $this->authorize('moderateResponses', $response->poll);

        $response->is_excluded = ! $response->is_excluded;
        $response->save();

        return back()->with('success', $response->is_excluded
            ? 'Прохождение исключено из статистики.'
            : 'Прохождение снова учитывается в статистике.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PollIndexRequest;
use App\Http\Requests\PollRequest;
use App\Models\Category;
use App\Models\Poll;
use App\Models\Question;
use App\Services\PollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PollController extends Controller
{
    public function __construct(private PollService $polls) {}

    public function index(PollIndexRequest $request): View
    {
        $this->authorize('viewAny', Poll::class);
        $filters = $request->validated();

        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';

        $polls = Poll::query()
            ->with('category')
            ->withCount('responses')
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $escaped = addcslashes($search, '%_\\');
                $q->where('title', 'like', '%'.$escaped.'%');
            })
            ->orderBy($sort, $direction)
            ->orderBy('id', $direction)
            ->paginate(10)
            ->withQueryString(); 

        $categories = Category::orderBy('title')->get();

        return view('admin.polls.index', compact('polls', 'categories', 'filters', 'sort', 'direction'));
    }

    public function trash(): View
    {
        $this->authorize('viewAny', Poll::class);

        $polls = Poll::onlyTrashed()
            ->with('category')
            ->withCount('responses')
            ->orderByDesc('deleted_at')
            ->paginate(10);

        return view('admin.polls.trash', compact('polls'));
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Poll::class);

        return view('admin.polls.form', [
            'poll' => new Poll,
            'categories' => Category::orderBy('title')->get(),
            'questions' => [],
            'mode' => Poll::EDIT_FULL,
        ]);
    }

    public function store(PollRequest $request): RedirectResponse
    {
        $poll = $this->polls->create($request->validated(), $request->user());

        return redirect()->route('admin.polls.show', $poll)->with('success', 'Опрос создан (черновик).');
    }

    public function show(Poll $poll): View
    {
        $this->authorize('view', $poll);
        $poll->load(['category', 'questions.options']);
        $poll->loadCount(['responses', 'shortLinks']);

        return view('admin.polls.show', [
            'poll' => $poll,
            'mode' => $poll->editMode(),
        ]);
    }

    public function edit(Poll $poll): View
    {
        $this->authorize('update', $poll);
        $poll->load('questions.options');

        return view('admin.polls.form', [
            'poll' => $poll,
            'categories' => Category::orderBy('title')->get(),
            'questions' => $poll->questions->map(fn (Question $q) => $q->toFormArray())->all(),
            'mode' => $poll->editMode(),
        ]);
    }

    public function update(PollRequest $request, Poll $poll): RedirectResponse
    {
        $this->polls->update($poll, $request->validated());

        return redirect()->route('admin.polls.show', $poll)->with('success', 'Опрос сохранён.');
    }

    public function destroy(Poll $poll): RedirectResponse
    {
        $this->authorize('delete', $poll);
        $poll->delete();

        return redirect()->route('admin.polls.index')->with('success', 'Опрос удалён.');
    }

    public function copy(Poll $poll): RedirectResponse
    {
        $this->authorize('copy', $poll);
        $copy = $this->polls->copy($poll);

        return redirect()->route('admin.polls.show', $copy)->with('success', "Создана копия: «{$copy->title}».");
    }

    public function changeStatus(Request $request, Poll $poll): RedirectResponse
    {
        $this->authorize('changeStatus', $poll);
        $request->validate(['status' => ['required', 'in:published,closed']]);

        $this->polls->changeStatus($poll, $request->input('status'));

        return back()->with('success', 'Статус изменён: '.$poll->statusLabel().'.');
    }
}

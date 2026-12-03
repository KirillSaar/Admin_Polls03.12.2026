<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShortLinkRequest;
use App\Models\Poll;
use App\Models\ShortLink;
use App\Services\ShortLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use RuntimeException;

class ShortLinkController extends Controller
{
    public function __construct(private ShortLinkService $links) {}

    public function index(Poll $poll): View
    {
        $this->authorize('view', $poll);
        $links = $poll->shortLinks()->orderByDesc('id')->get();

        return view('admin.links.index', compact('poll', 'links'));
    }

    public function store(ShortLinkRequest $request, Poll $poll): RedirectResponse
    {
        try {
            $link = $this->links->create($poll, $request->validated());
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.links.index', $poll)->with('link_created', $link->url());
    }

    public function toggle(ShortLink $link): RedirectResponse
    {
        $this->authorize('manageLinks', $link->poll);
        $this->links->toggle($link);

        return back()->with('success', $link->is_active ? 'Ссылка активирована.' : 'Ссылка деактивирована.');
    }

    public function destroy(ShortLink $link): RedirectResponse
    {
        $this->authorize('manageLinks', $link->poll);
        $link->delete(); 

        return back()->with('success', 'Ссылка удалена.');
    }
}

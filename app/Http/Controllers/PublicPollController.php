<?php

namespace App\Http\Controllers;

use App\Services\PollAccessService;
use App\Services\SubmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;

class PublicPollController extends Controller
{
    public function __construct(
        private PollAccessService $access,
        private SubmissionService $submissions,
    ) {}

    public function show(Request $request, string $code): View
    {
        if ($request->session()->get('poll_thanks') === $code) {
            return view('public.thanks', ['title' => $request->session()->get('poll_thanks_title')]);
        }

        [$link, $poll] = $this->access->resolve($code);

        if ($this->access->completedByBrowser($request, $link)) {
            return view('public.message', ['title' => 'Вы уже прошли этот опрос', 'details' => null]);
        }

        $poll->load(['category', 'questions.options']);
        $this->submissions->registerVisit($request, $link);
        $token = $this->submissions->issueToken($link, $request->old('form_token'));

        return view('public.poll', compact('link', 'poll', 'token'));
    }

    public function submit(Request $request, string $code): RedirectResponse
    {
        [$link, $poll] = $this->access->resolve($code);

        if ($this->access->completedByBrowser($request, $link)) {
            return redirect()->route('public.poll', $code);
        }

        $response = $this->submissions->submit($request, $link, $poll);

        if ($response === null) {
            return redirect()->route('public.poll', $code);
        }

        Cookie::queue(PollAccessService::doneCookie($link), '1', 60 * 24 * 365);

        return redirect()->route('public.poll', $code)
            ->with('poll_thanks', $code)
            ->with('poll_thanks_title', $poll->title);
    }
}

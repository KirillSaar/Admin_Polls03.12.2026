<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('admin.auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $key = 'login|'.Str::lower($request->input('login')).'|'.$request->ip();
        $maxAttempts = config('polls.login_max_attempts');

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return $this->lockedOut($key);
        }

        $credentials = $request->only('login', 'password');
        if (! Auth::attempt($credentials)) {
            RateLimiter::hit($key, config('polls.login_decay_seconds'));

            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                return $this->lockedOut($key);
            }

            return back()
                ->withInput($request->only('login'))
                ->withErrors(['login' => 'Неверный логин или пароль.']);
        }

        RateLimiter::clear($key);  
        $request->session()->regenerate(); 

        return redirect()->intended(route('admin.polls.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function lockedOut(string $key): RedirectResponse
    {
        $seconds = RateLimiter::availableIn($key);

        return back()
            ->withInput(request()->only('login'))
            ->with('lockout_seconds', $seconds)
            ->withErrors(['login' => "Слишком много попыток входа. Повторите через {$seconds} сек."]);
    }
}

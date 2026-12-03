<?php

use App\Http\Controllers\Admin\ApiTokenController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\PollController;
use App\Http\Controllers\Admin\ResponseController;
use App\Http\Controllers\Admin\ShortLinkController;
use App\Http\Controllers\Admin\StatsController;
use App\Http\Controllers\PublicPollController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/admin'));

Route::prefix('admin')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('login', [AuthController::class, 'login'])->name('login.attempt');
    });

    Route::middleware('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', fn () => redirect()->route('admin.polls.index'))->name('admin.home');

        Route::resource('categories', CategoryController::class)->except('show')->names('admin.categories');

        Route::get('polls/trash', [PollController::class, 'trash'])->name('admin.polls.trash');
        Route::resource('polls', PollController::class)->names('admin.polls');
        Route::post('polls/{poll}/copy', [PollController::class, 'copy'])->name('admin.polls.copy');
        Route::post('polls/{poll}/status', [PollController::class, 'changeStatus'])->name('admin.polls.status');

        Route::get('polls/{poll}/links', [ShortLinkController::class, 'index'])->name('admin.links.index');
        Route::post('polls/{poll}/links', [ShortLinkController::class, 'store'])->name('admin.links.store');
        Route::post('links/{link}/toggle', [ShortLinkController::class, 'toggle'])->name('admin.links.toggle');
        Route::delete('links/{link}', [ShortLinkController::class, 'destroy'])->name('admin.links.destroy');

        // Ответы и статистика доступны и для удалённых опросов (только просмотр)
        Route::get('polls/{poll}/responses/export', [ResponseController::class, 'export'])
            ->withTrashed()->name('admin.responses.export');
        Route::get('polls/{poll}/responses', [ResponseController::class, 'index'])
            ->withTrashed()->name('admin.responses.index');
        Route::post('responses/{response}/exclude', [ResponseController::class, 'toggleExclude'])
            ->name('admin.responses.exclude');
        Route::get('polls/{poll}/stats', [StatsController::class, 'show'])
            ->withTrashed()->name('admin.stats.show');

        Route::get('audit', [AuditController::class, 'index'])->name('admin.audit.index');

        Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('admin.tokens.index');
        Route::post('api-tokens', [ApiTokenController::class, 'store'])->name('admin.tokens.store');
        Route::delete('api-tokens/{token}', [ApiTokenController::class, 'destroy'])->name('admin.tokens.destroy');
    });
});

// Публичная страница опроса по короткой ссылке: 12 символов [a-f0-9] (вариант 7)
Route::get('/{code}', [PublicPollController::class, 'show'])
    ->where('code', config('polls.code_pattern'))
    ->name('public.poll');
Route::post('/{code}', [PublicPollController::class, 'submit'])
    ->where('code', config('polls.code_pattern'))
    ->middleware('throttle:poll-submit')
    ->name('public.poll.submit');

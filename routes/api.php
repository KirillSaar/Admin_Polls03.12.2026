<?php

use App\Http\Controllers\Api\PollStatsController;
use Illuminate\Support\Facades\Route;

// Сначала проверка токена (401), затем лимит 60 запросов в минуту на токен (429)
Route::get('polls/{poll}/stats', [PollStatsController::class, 'show'])
    ->whereNumber('poll')
    ->middleware(['api.token', 'throttle:api-token'])
    ->name('api.polls.stats');

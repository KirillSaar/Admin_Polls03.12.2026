<?php

use App\Http\Middleware\AuthenticateApiToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Неавторизованных отправляем на форму входа админки
        $middleware->redirectGuestsTo('/admin/login');
        $middleware->redirectUsersTo('/admin/polls');

        $middleware->alias([
            'api.token' => AuthenticateApiToken::class,
        ]);

        // Проверка токена должна выполняться раньше лимита запросов,
        // иначе лимитер не знает id токена и все токены делят один общий лимит
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\ThrottleRequests::class,
            prepend: AuthenticateApiToken::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Для /api/* все ошибки (401, 404, 422, 429) отдаются в JSON
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );
    })
    ->create();

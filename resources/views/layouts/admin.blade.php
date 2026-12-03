<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Админ-панель') — Admin Polls</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="topbar">
    <a class="brand" href="{{ route('admin.polls.index') }}">Admin Polls</a>
    @auth
        <nav>
            <a href="{{ route('admin.polls.index') }}" @class(['active' => request()->routeIs('admin.polls.*') && ! request()->routeIs('admin.polls.trash')])>Опросы</a>
            <a href="{{ route('admin.categories.index') }}" @class(['active' => request()->routeIs('admin.categories.*')])>Категории</a>
            <a href="{{ route('admin.polls.trash') }}" @class(['active' => request()->routeIs('admin.polls.trash')])>Удалённые</a>
            <a href="{{ route('admin.audit.index') }}" @class(['active' => request()->routeIs('admin.audit.*')])>Журнал</a>
            @can('viewAny', App\Models\ApiToken::class)
                <a href="{{ route('admin.tokens.index') }}" @class(['active' => request()->routeIs('admin.tokens.*')])>API-токены</a>
            @endcan
        </nav>
        <div class="user">
            <span>{{ auth()->user()->name }} ({{ auth()->user()->roleLabel() }})</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-small">Выйти</button>
            </form>
        </div>
    @endauth
</header>

<main class="container">
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    @yield('content')
</main>
@stack('scripts')
</body>
</html>

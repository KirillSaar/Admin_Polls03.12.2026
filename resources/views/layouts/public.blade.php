<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Опрос')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="public">
<main class="container narrow">
    @yield('content')
</main>
@stack('scripts')
</body>
</html>

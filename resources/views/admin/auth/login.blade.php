@extends('layouts.admin')
@section('title', 'Вход')

@section('content')
    <div class="card login-card">
        <h1>Вход в админ-панель</h1>
        <form method="POST" action="{{ route('login.attempt') }}" class="form">
            @csrf
            <label>Логин
                <input type="text" name="login" value="{{ old('login') }}" required autofocus maxlength="64">
            </label>
            <label>Пароль
                <input type="password" name="password" required>
            </label>
            @error('login')
                <div class="field-error">
                    @if (session('lockout_seconds'))
                        Слишком много попыток входа. Повторите через
                        <span id="lockout" data-seconds="{{ (int) session('lockout_seconds') }}">{{ (int) session('lockout_seconds') }}</span> сек.
                    @else
                        {{ $message }}
                    @endif
                </div>
            @enderror
            <button type="submit" class="btn btn-primary">Войти</button>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        // Обратный отсчёт до окончания блокировки
        (function () {
            const el = document.getElementById('lockout');
            if (!el) return;
            let s = parseInt(el.dataset.seconds, 10);
            const timer = setInterval(function () {
                s -= 1;
                el.textContent = Math.max(s, 0);
                if (s <= 0) clearInterval(timer);
            }, 1000);
        })();
    </script>
@endpush

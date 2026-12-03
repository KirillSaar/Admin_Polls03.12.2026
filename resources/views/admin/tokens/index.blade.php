@extends('layouts.admin')
@section('title', 'API-токены')

@section('content')
    <h1>API-токены</h1>

    @if (session('plain_token'))
        <div class="alert alert-warn">
            Новый токен (показывается один раз): <code class="token">{{ session('plain_token') }}</code>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.tokens.store') }}" class="form card">
        @csrf
        <div class="row">
            <label>Название *
                <input type="text" name="name" value="{{ old('name') }}" required maxlength="64">
            </label>
        </div>
        @error('name') <div class="field-error">{{ $message }}</div> @enderror
        <div class="form-actions"><button class="btn btn-primary" type="submit">Создать токен</button></div>
        <p class="muted small">Использование: <code>GET {{ url('/api/polls/{id}/stats') }}</code> с заголовком <code>Authorization: Bearer &lt;токен&gt;</code></p>
    </form>

    <table class="table">
        <thead><tr><th>Название</th><th>Создал</th><th>Создан</th><th>Последнее использование</th><th>Статус</th><th></th></tr></thead>
        <tbody>
        @forelse ($tokens as $token)
            <tr>
                <td>{{ $token->name }}</td>
                <td>{{ $token->user->login }}</td>
                <td>{{ App\Support\Tz::display($token->created_at) }}</td>
                <td>{{ App\Support\Tz::display($token->last_used_at) }}</td>
                <td>{{ $token->revoked_at ? 'отозван '.App\Support\Tz::display($token->revoked_at) : 'активен' }}</td>
                <td>
                    @if (! $token->revoked_at)
                        <form method="POST" action="{{ route('admin.tokens.destroy', $token) }}" onsubmit="return confirm('Отозвать токен?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-small btn-danger" type="submit">Отозвать</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">Токенов нет.</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection

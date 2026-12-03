@extends('layouts.admin')
@section('title', 'Журнал действий')

@section('content')
    <h1>Журнал действий</h1>

    <form method="GET" class="filters">
        <select name="user_id">
            <option value="">Все пользователи</option>
            @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected(($filters['user_id'] ?? null) == $user->id)>{{ $user->login }}</option>
            @endforeach
        </select>
        <select name="entity_type">
            <option value="">Все сущности</option>
            @foreach ($entities as $entity)
                <option value="{{ $entity }}" @selected(($filters['entity_type'] ?? null) === $entity)>{{ $entity }}</option>
            @endforeach
        </select>
        <label>с <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></label>
        <label>по <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></label>
        <button class="btn" type="submit">Применить</button>
        <a class="btn btn-link" href="{{ route('admin.audit.index') }}">Сбросить</a>
    </form>

    <table class="table">
        <thead>
        <tr><th>Дата ({{ App\Support\Tz::zone() }})</th><th>Пользователь</th><th>IP</th><th>Действие</th><th>Сущность</th><th>Было</th><th>Стало</th></tr>
        </thead>
        <tbody>
        @forelse ($logs as $log)
            <tr>
                <td>{{ App\Support\Tz::display($log->created_at, 'd.m.Y H:i:s') }}</td>
                <td>{{ $log->user_login }}</td>
                <td>{{ $log->ip }}</td>
                <td>{{ App\Models\AuditLog::ACTIONS[$log->action] ?? $log->action }}</td>
                <td>{{ $log->entity_type }} #{{ $log->entity_id }}</td>
                <td><pre class="json">{{ $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '' }}</pre></td>
                <td><pre class="json">{{ $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '' }}</pre></td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted">Записей нет.</td></tr>
        @endforelse
        </tbody>
    </table>

    {{ $logs->links() }}
@endsection

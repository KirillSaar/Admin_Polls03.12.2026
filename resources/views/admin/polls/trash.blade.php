@extends('layouts.admin')
@section('title', 'Удалённые опросы')

@section('content')
    <h1>Удалённые опросы</h1>
    <p class="muted">Восстановление невозможно. Ответы и статистика доступны только для просмотра.</p>

    <table class="table">
        <thead>
        <tr><th>Заголовок</th><th>Категория</th><th>Статус</th><th>Ответов</th><th>Удалён</th><th></th></tr>
        </thead>
        <tbody>
        @forelse ($polls as $poll)
            <tr>
                <td>{{ $poll->title }}</td>
                <td>{{ $poll->category->title }}</td>
                <td>{{ $poll->statusLabel() }}</td>
                <td>{{ $poll->responses_count }}</td>
                <td>{{ App\Support\Tz::display($poll->deleted_at) }}</td>
                <td class="actions">
                    <a class="btn btn-small" href="{{ route('admin.responses.index', $poll) }}">Ответы</a>
                    <a class="btn btn-small" href="{{ route('admin.stats.show', $poll) }}">Статистика</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">Удалённых опросов нет.</td></tr>
        @endforelse
        </tbody>
    </table>

    {{ $polls->links() }}
@endsection

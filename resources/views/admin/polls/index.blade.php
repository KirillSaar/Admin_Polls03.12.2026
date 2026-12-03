@extends('layouts.admin')
@section('title', 'Опросы')

@php
    // Ссылка сортировки по столбцу: сохраняет остальные фильтры из адресной строки
    $sortUrl = function (string $column) use ($sort, $direction) {
        $dir = ($sort === $column && $direction === 'desc') ? 'asc' : 'desc';
        return request()->fullUrlWithQuery(['sort' => $column, 'direction' => $dir, 'page' => null]);
    };
    $arrow = fn (string $column) => $sort === $column ? ($direction === 'desc' ? ' ↓' : ' ↑') : '';
@endphp

@section('content')
    <div class="page-head">
        <h1>Опросы</h1>
        @can('create', App\Models\Poll::class)
            <a class="btn btn-primary" href="{{ route('admin.polls.create') }}">Создать опрос</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('admin.polls.index') }}" class="filters">
        <input type="search" name="search" placeholder="Поиск по заголовку" value="{{ $filters['search'] ?? '' }}">
        <select name="category_id">
            <option value="">Все категории</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected(($filters['category_id'] ?? null) == $category->id)>{{ $category->title }}</option>
            @endforeach
        </select>
        <select name="status">
            <option value="">Все статусы</option>
            @foreach (App\Models\Poll::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <button class="btn" type="submit">Применить</button>
        <a class="btn btn-link" href="{{ route('admin.polls.index') }}">Сбросить</a>
    </form>

    <table class="table">
        <thead>
        <tr>
            <th>Заголовок</th>
            <th>Категория</th>
            <th>Статус</th>
            <th><a href="{{ $sortUrl('responses_count') }}">Ответов{{ $arrow('responses_count') }}</a></th>
            <th><a href="{{ $sortUrl('created_at') }}">Создан{{ $arrow('created_at') }}</a></th>
        </tr>
        </thead>
        <tbody>
        @forelse ($polls as $poll)
            <tr>
                <td><a href="{{ route('admin.polls.show', $poll) }}">{{ $poll->title }}</a></td>
                <td>{{ $poll->category->title }}</td>
                <td><span class="badge badge-{{ $poll->status }}">{{ $poll->statusLabel() }}</span></td>
                <td>{{ $poll->responses_count }}</td>
                <td>{{ App\Support\Tz::display($poll->created_at) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted">Опросы не найдены.</td></tr>
        @endforelse
        </tbody>
    </table>

    {{ $polls->links() }}
@endsection

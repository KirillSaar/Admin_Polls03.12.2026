@extends('layouts.admin')
@section('title', 'Короткие ссылки')

@section('content')
    <div class="page-head">
        <h1>{{ $poll->title }}</h1>
        <span class="badge badge-{{ $poll->status }}">{{ $poll->statusLabel() }}</span>
    </div>
    @include('admin.polls._nav')

    @if (session('link_created'))
        {{-- Flash: исчезает после обновления страницы --}}
        <div class="alert alert-success">
            Короткая ссылка создана: <a href="{{ session('link_created') }}" target="_blank">{{ session('link_created') }}</a>
        </div>
    @endif

    @can('manageLinks', $poll)
        <form method="POST" action="{{ route('admin.links.store', $poll) }}" class="form card">
            <h2>Новая ссылка</h2>
            @csrf
            <div class="row">
                <label>Название *
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="64" placeholder="Название ссылки-опроса">
                </label>
                <label>Лимит прохождений
                    <input type="number" name="max_responses" value="{{ old('max_responses') }}" min="1">
                </label>
                <label>Срок действия ({{ App\Support\Tz::zone() }})
                    <input type="datetime-local" name="expires_at" value="{{ old('expires_at') }}">
                </label>
            </div>
            @foreach (['name', 'max_responses', 'expires_at'] as $field)
                @error($field) <div class="field-error">{{ $message }}</div> @enderror
            @endforeach
            <div class="form-actions"><button class="btn btn-primary" type="submit">Создать ссылку</button></div>
        </form>
    @endcan

    <table class="table">
        <thead>
        <tr>
            <th>URL</th><th>Название</th><th>Переходов</th><th>Прохождений</th><th>Конверсия</th>
            <th>Остаток лимита</th><th>Срок</th><th>Статус</th><th></th>
        </tr>
        </thead>
        <tbody>
        @forelse ($links as $link)
            <tr>
                <td><a href="{{ $link->url() }}" target="_blank"><code>{{ $link->url() }}</code></a></td>
                <td>{{ $link->name }}</td>
                <td>{{ $link->visits_count }}</td>
                <td>{{ $link->responses_count }}</td>
                <td>{{ $link->conversion() }}</td>
                <td>{{ $link->remaining() ?? '∞' }}</td>
                <td>{{ App\Support\Tz::display($link->expires_at) }}</td>
                <td>{{ $link->statusLabel() }}</td>
                <td class="actions">
                    @can('manageLinks', $poll)
                        <form method="POST" action="{{ route('admin.links.toggle', $link) }}">
                            @csrf
                            <button class="btn btn-small" type="submit">{{ $link->is_active ? 'Деактивировать' : 'Активировать' }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.links.destroy', $link) }}" onsubmit="return confirm('Удалить ссылку без возможности восстановления?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-small btn-danger" type="submit">Удалить</button>
                        </form>
                    @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="muted">Ссылок пока нет.</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection

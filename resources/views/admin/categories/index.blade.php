@extends('layouts.admin')
@section('title', 'Категории')

@section('content')
    <div class="page-head">
        <h1>Категории</h1>
        @can('create', App\Models\Category::class)
            <a class="btn btn-primary" href="{{ route('admin.categories.create') }}">Добавить категорию</a>
        @endcan
    </div>

    <table class="table">
        <thead>
        <tr><th>Заголовок</th><th>Опросов</th><th></th></tr>
        </thead>
        <tbody>
        @forelse ($categories as $category)
            <tr>
                <td>{{ $category->title }}</td>
                <td>{{ $category->polls_count }}</td>
                <td class="actions">
                    @can('update', $category)
                        <a class="btn btn-small" href="{{ route('admin.categories.edit', $category) }}">Изменить</a>
                    @endcan
                    @can('delete', $category)
                        <form method="POST" action="{{ route('admin.categories.destroy', $category) }}"
                              onsubmit="return confirm('Удалить категорию?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-small btn-danger">Удалить</button>
                        </form>
                    @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="3" class="muted">Категорий пока нет.</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection

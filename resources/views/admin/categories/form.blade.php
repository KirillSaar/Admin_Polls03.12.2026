@extends('layouts.admin')
@section('title', $category->exists ? 'Изменить категорию' : 'Новая категория')

@section('content')
    <h1>{{ $category->exists ? 'Изменить категорию' : 'Новая категория' }}</h1>

    <form method="POST" class="form card"
          action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}">
        @csrf
        @if ($category->exists) @method('PUT') @endif

        <label>Заголовок *
            <input type="text" name="title" value="{{ old('title', $category->title) }}" required minlength="3" maxlength="255">
        </label>
        @error('title') <div class="field-error">{{ $message }}</div> @enderror

        <div class="form-actions">
            <button class="btn btn-primary" type="submit">Сохранить</button>
            <a class="btn" href="{{ route('admin.categories.index') }}">Отмена</a>
        </div>
    </form>
@endsection

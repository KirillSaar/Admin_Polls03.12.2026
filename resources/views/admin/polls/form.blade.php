@extends('layouts.admin')
@section('title', $poll->exists ? 'Редактирование опроса' : 'Новый опрос')

@php
    // При ошибке валидации восстанавливаем всё, что ввёл пользователь, включая динамические вопросы
    $initialQuestions = old('questions', $questions);
@endphp

@section('content')
    <h1>{{ $poll->exists ? 'Редактирование опроса' : 'Новый опрос' }}</h1>
    @if ($poll->exists) @include('admin.polls._nav') @endif

    @if ($mode === App\Models\Poll::EDIT_LOCKED)
        <div class="alert alert-info">Опрос опубликован или закрыт: можно менять тексты, категорию, период и порядок вопросов. Добавлять/удалять вопросы и варианты, менять типы и параметры нельзя.</div>
    @elseif ($mode === App\Models\Poll::EDIT_ANSWERED)
        <div class="alert alert-info">На опрос уже есть ответы: можно менять только заголовок, описание, период и тексты вопросов и вариантов.</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">Исправьте ошибки в форме.</div>
    @endif

    <form method="POST" class="form" id="poll-form"
          action="{{ $poll->exists ? route('admin.polls.update', $poll) : route('admin.polls.store') }}">
        @csrf
        @if ($poll->exists) @method('PUT') @endif

        <div class="card">
            <label>Заголовок *
                <input type="text" name="title" value="{{ old('title', $poll->title) }}" required minlength="3" maxlength="255">
            </label>
            @error('title') <div class="field-error">{{ $message }}</div> @enderror

            <label>Описание *
                <textarea name="description" rows="3" required maxlength="2000">{{ old('description', $poll->description) }}</textarea>
            </label>
            @error('description') <div class="field-error">{{ $message }}</div> @enderror

            <label>Категория *
                <select name="category_id" required @disabled($mode === App\Models\Poll::EDIT_ANSWERED)>
                    <option value="">— выберите —</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(old('category_id', $poll->category_id) == $category->id)>{{ $category->title }}</option>
                    @endforeach
                </select>
            </label>
            @if ($mode === App\Models\Poll::EDIT_ANSWERED)
                <input type="hidden" name="category_id" value="{{ $poll->category_id }}">
            @endif
            @error('category_id') <div class="field-error">{{ $message }}</div> @enderror

            <div class="row">
                <label>Начало ({{ App\Support\Tz::zone() }})
                    <input type="datetime-local" name="starts_at" value="{{ old('starts_at', App\Support\Tz::input($poll->starts_at)) }}">
                </label>
                <label>Окончание ({{ App\Support\Tz::zone() }})
                    <input type="datetime-local" name="ends_at" value="{{ old('ends_at', App\Support\Tz::input($poll->ends_at)) }}">
                </label>
            </div>
            @error('starts_at') <div class="field-error">{{ $message }}</div> @enderror
            @error('ends_at') <div class="field-error">{{ $message }}</div> @enderror
        </div>

        <h2>Вопросы</h2>
        @error('questions') <div class="field-error">{{ $message }}</div> @enderror
        <div id="questions-root"></div>

        <div class="form-actions">
            <button class="btn btn-primary" type="submit">Сохранить</button>
            <a class="btn" href="{{ $poll->exists ? route('admin.polls.show', $poll) : route('admin.polls.index') }}">Отмена</a>
        </div>
    </form>

    {{-- Данные для JS-конструктора вопросов. @json экранирует <, >, &, кавычки --}}
    @php
        $formData = [
            'questions' => $initialQuestions,
            'errors' => $errors->toArray(),
            'mode' => $mode,
            'types' => App\Models\Question::TYPES,
        ];
    @endphp
    <script type="application/json" id="poll-form-data">@json($formData)</script>
@endsection

@push('scripts')
    <script src="{{ asset('js/poll-form.js') }}"></script>
@endpush

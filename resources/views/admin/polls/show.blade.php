@extends('layouts.admin')
@section('title', $poll->title)

@section('content')
    <div class="page-head">
        <h1>{{ $poll->title }}</h1>
        <span class="badge badge-{{ $poll->status }}">{{ $poll->statusLabel() }}</span>
    </div>
    @include('admin.polls._nav')

    @error('status') <div class="alert alert-error">{{ $message }}</div> @enderror

    <div class="card">
        <p>{{ $poll->description }}</p>
        <dl class="meta">
            <dt>Категория</dt><dd>{{ $poll->category->title }}</dd>
            <dt>Период</dt>
            <dd>{{ App\Support\Tz::display($poll->starts_at) }} — {{ App\Support\Tz::display($poll->ends_at) }} ({{ App\Support\Tz::zone() }})</dd>
            <dt>Ответов</dt><dd>{{ $poll->responses_count }}</dd>
            <dt>Ссылок</dt><dd>{{ $poll->short_links_count }}</dd>
            <dt>Режим редактирования</dt>
            <dd>
                @switch($mode)
                    @case(App\Models\Poll::EDIT_FULL) можно менять всё @break
                    @case(App\Models\Poll::EDIT_LOCKED) только тексты, категория, период и порядок вопросов @break
                    @default есть ответы: только заголовок, описание, период и тексты
                @endswitch
            </dd>
        </dl>

        <div class="toolbar">
            @can('update', $poll)
                <a class="btn" href="{{ route('admin.polls.edit', $poll) }}">Редактировать</a>
            @endcan
            @can('copy', $poll)
                <form method="POST" action="{{ route('admin.polls.copy', $poll) }}">
                    @csrf <button class="btn" type="submit">Копировать</button>
                </form>
            @endcan
            @can('changeStatus', $poll)
                @if (in_array($poll->status, [App\Models\Poll::DRAFT, App\Models\Poll::CLOSED], true))
                    <form method="POST" action="{{ route('admin.polls.status', $poll) }}">
                        @csrf <input type="hidden" name="status" value="published">
                        <button class="btn btn-primary" type="submit">Опубликовать</button>
                    </form>
                @endif
                @if ($poll->status === App\Models\Poll::PUBLISHED)
                    <form method="POST" action="{{ route('admin.polls.status', $poll) }}">
                        @csrf <input type="hidden" name="status" value="closed">
                        <button class="btn" type="submit">Закрыть</button>
                    </form>
                @endif
            @endcan
            @can('delete', $poll)
                <form method="POST" action="{{ route('admin.polls.destroy', $poll) }}" onsubmit="return confirm('Удалить опрос? Восстановить его будет нельзя.')">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger" type="submit">Удалить</button>
                </form>
            @endcan
        </div>
    </div>

    <h2>Вопросы</h2>
    @foreach ($poll->questions as $question)
        <div class="card question-view">
            <div class="muted">{{ $question->position }}. {{ $question->typeLabel() }}
                @if ($question->type === App\Models\Question::MULTIPLE) (выбрать от {{ $question->min_choices }} до {{ $question->max_choices }}) @endif
                @if ($question->type === App\Models\Question::SCALE) (1–{{ $question->scale_max }}) @endif
            </div>
            <strong>{{ $question->text }}@if ($question->is_required) <span class="req">*</span>@endif</strong>
            @if ($question->hasOptions())
                <ul>
                    @foreach ($question->options as $option)
                        <li>{{ $option->text }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach
@endsection

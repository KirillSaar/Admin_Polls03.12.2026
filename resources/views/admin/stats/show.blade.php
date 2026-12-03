@extends('layouts.admin')
@section('title', 'Статистика')

@use('App\Support\Plural')

@section('content')
    <div class="page-head">
        <h1>{{ $poll->title }} @if ($poll->trashed()) <span class="badge">удалён</span> @endif</h1>
    </div>
    @unless ($poll->trashed()) @include('admin.polls._nav') @endunless

    <form method="GET" class="filters">
        <select name="link_id">
            <option value="">Все ссылки</option>
            @foreach ($links as $link)
                <option value="{{ $link->id }}" @selected(($filters['link_id'] ?? null) == $link->id)>{{ $link->name }} ({{ $link->code }}){{ $link->trashed() ? ' — удалена' : '' }}</option>
            @endforeach
        </select>
        <label>с <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></label>
        <label>по <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></label>
        <button class="btn" type="submit">Применить</button>
        <a class="btn btn-link" href="{{ route('admin.stats.show', $poll) }}">Сбросить</a>
    </form>

    <p>Всего прохождений (без исключённых): <strong>{{ $stats['total'] }}</strong></p>

    @foreach ($stats['questions'] as $q)
        <div class="card stats-question">
            <h3>{{ $q['text'] }}
                <span class="muted">({{ App\Models\Question::TYPES[$q['type']] }}) — ответили {{ $q['answered'] }}</span>
            </h3>
            @if ($q['skipped'] !== null)
                <p class="muted">Пропусков: {{ $q['skipped'] }}</p>
            @endif

            @if ($q['type'] === 'single' || $q['type'] === 'multiple')
                <ul class="bars">
                    @foreach ($q['options'] as $option)
                        <li>
                            <span>{{ $option['text'] }} – {{ Plural::answers($option['count']) }} ({{ $option['percent'] }} %)</span>
                            <span class="bar"><span style="width: {{ min(100, $option['percent']) }}%"></span></span>
                        </li>
                    @endforeach
                </ul>
                @if ($q['type'] === 'multiple')
                    <p class="muted small">Процент считается от числа ответивших на вопрос; можно было выбрать несколько вариантов, поэтому сумма может превышать 100 %.</p>
                @endif
            @elseif ($q['type'] === 'scale')
                <p>Среднее: <strong>{{ $q['average'] !== null ? number_format($q['average'], 2, ',', '') : '—' }}</strong>,
                   медиана: <strong>{{ $q['median'] ?? '—' }}</strong></p>
                <ul class="bars">
                    @foreach ($q['distribution'] as $value => $count)
                        <li>
                            <span>{{ $value }} – {{ Plural::answers($count) }}</span>
                            <span class="bar"><span style="width: {{ $q['answered'] ? round($count * 100 / $q['answered']) : 0 }}%"></span></span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p>Ответов: {{ $q['answered'] }}. Последние:</p>
                <ul>
                    @forelse ($q['latest'] as $text)
                        <li class="prewrap">{{ $text }}</li>
                    @empty
                        <li class="muted">нет ответов</li>
                    @endforelse
                </ul>
            @endif
        </div>
    @endforeach
@endsection

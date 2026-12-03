@extends('layouts.admin')
@section('title', 'Ответы')

@section('content')
    <div class="page-head">
        <h1>{{ $poll->title }} @if ($poll->trashed()) <span class="badge">удалён</span> @endif</h1>
    </div>
    @unless ($poll->trashed()) @include('admin.polls._nav') @endunless

    <form method="GET" class="filters">
        <select name="link_id">
            <option value="">Все ссылки</option>
            @foreach ($links as $link)
                <option value="{{ $link->id }}" @selected(($filters['link_id'] ?? null) == $link->id)>
                    {{ $link->name }} ({{ $link->code }}){{ $link->trashed() ? ' — удалена' : '' }}
                </option>
            @endforeach
        </select>
        <label>с <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></label>
        <label>по <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></label>
        <label class="inline"><input type="checkbox" name="suspicious" value="1" @checked(! empty($filters['suspicious']))> только подозрительные</label>
        <button class="btn" type="submit">Применить</button>
        <a class="btn btn-link" href="{{ route('admin.responses.index', $poll) }}">Сбросить</a>
        <a class="btn" href="{{ route('admin.responses.export', array_merge(['poll' => $poll->id], request()->only(['link_id', 'date_from', 'date_to', 'suspicious']))) }}">Экспорт CSV</a>
    </form>
    @foreach (['link_id', 'date_from', 'date_to'] as $field)
        @error($field) <div class="field-error">{{ $message }}</div> @enderror
    @endforeach
    <p class="muted">Время указано в часовом поясе {{ App\Support\Tz::zone() }}. Найдено: {{ $responses->total() }}.</p>

    @forelse ($responses as $response)
        <div @class(['card', 'response', 'excluded' => $response->is_excluded])>
            <div class="response-head">
                <strong>#{{ $response->id }}</strong>
                <span>{{ App\Support\Tz::display($response->submitted_at, 'd.m.Y H:i:s') }}</span>
                <span>Длительность {{ $response->durationFormatted() }}</span>
                @if ($response->is_suspicious) <span class="badge badge-warn">подозрительное</span> @endif
                @if ($response->is_excluded) <span class="badge">исключено</span> @endif
                @can('moderateResponses', $poll)
                    @unless ($poll->trashed())
                        <form method="POST" action="{{ route('admin.responses.exclude', $response) }}">
                            @csrf
                            <button class="btn btn-small" type="submit">{{ $response->is_excluded ? 'Вернуть в статистику' : 'Исключить' }}</button>
                        </form>
                    @endunless
                @endcan
            </div>
            <dl class="meta">
                <dt>Ссылка</dt>
                <dd>{{ $response->shortLink->name }} (<code>{{ $response->shortLink->code }}</code>)
                    @if ($response->shortLink->trashed()) <span class="badge">ссылка удалена</span> @endif</dd>
                <dt>IP</dt><dd>{{ $response->ip }}</dd>
                <dt>User-Agent</dt><dd class="small">{{ $response->user_agent }}</dd>
            </dl>
            <table class="table compact">
                @foreach ($response->answers as $answer)
                    <tr>
                        {{-- Тексты на момент прохождения; всё экранируется {{ }} --}}
                        <th>{{ $answer->question_text }}</th>
                        <td class="prewrap">{{ $answer->displayValue() }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @empty
        <p class="muted">Ответов нет.</p>
    @endforelse

    {{ $responses->links() }}
@endsection

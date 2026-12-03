@extends('layouts.public')
@section('title', $poll->title)

@section('content')
    <div class="card">
        <div class="muted">{{ $poll->category->title }}</div>
        <h1>{{ $poll->title }}</h1>
        <p class="prewrap">{{ $poll->description }}</p>
        <p class="muted small">Вопросы, отмеченные <span class="req">*</span>, обязательны.</p>
    </div>

    @if ($errors->any())
        <div class="alert alert-error">Проверьте ответы: некоторые заполнены неверно.</div>
    @endif
    @error('answers') <div class="alert alert-error">{{ $message }}</div> @enderror
    @error('form_token') <div class="alert alert-error">{{ $message }}</div> @enderror

    <form method="POST" action="{{ route('public.poll.submit', $link->code) }}" id="take-form">
        @csrf
        <input type="hidden" name="form_token" value="{{ $token->token }}">

        @foreach ($poll->questions as $question)
            @php $name = 'answers['.$question->id.']'; $oldKey = 'answers.'.$question->id; @endphp
            <fieldset class="card question"
                      data-type="{{ $question->type }}"
                      data-required="{{ $question->is_required ? 1 : 0 }}"
                      data-min="{{ $question->min_choices ?? 0 }}"
                      data-max="{{ $question->max_choices ?? 0 }}">
                <legend>{{ $loop->iteration }}. {{ $question->text }}@if ($question->is_required) <span class="req">*</span>@endif</legend>

                @switch($question->type)
                    @case('single')
                        @foreach ($question->options as $option)
                            <label class="choice">
                                <input type="radio" name="{{ $name }}" value="{{ $option->id }}" @checked((string) old($oldKey) === (string) $option->id)>
                                {{ $option->text }}
                            </label>
                        @endforeach
                        @break

                    @case('multiple')
                        <div class="muted small">Выберите от {{ $question->min_choices }} до {{ $question->max_choices }}</div>
                        @php $oldValues = array_map('strval', (array) old($oldKey, [])); @endphp
                        @foreach ($question->options as $option)
                            <label class="choice">
                                <input type="checkbox" name="{{ $name }}[]" value="{{ $option->id }}" @checked(in_array((string) $option->id, $oldValues, true))>
                                {{ $option->text }}
                            </label>
                        @endforeach
                        @break

                    @case('scale')
                        <div class="scale">
                            @for ($v = 1; $v <= $question->scale_max; $v++)
                                <label class="scale-item">
                                    <input type="radio" name="{{ $name }}" value="{{ $v }}" @checked((string) old($oldKey) === (string) $v)>
                                    <span>{{ $v }}</span>
                                </label>
                            @endfor
                        </div>
                        @break

                    @case('text')
                        <textarea name="{{ $name }}" rows="3" maxlength="500">{{ old($oldKey) }}</textarea>
                        @break
                @endswitch

                @error($oldKey) <div class="field-error">{{ $message }}</div> @enderror
            </fieldset>
        @endforeach

        <button type="submit" class="btn btn-primary btn-big" id="finish-btn">Завершить опрос</button>
    </form>
@endsection

@push('scripts')
    <script src="{{ asset('js/poll-take.js') }}"></script>
@endpush

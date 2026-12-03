@extends('layouts.public')
@section('title', 'Спасибо')

@section('content')
    <div class="card center">
        <h1>Спасибо за прохождение опроса</h1>
        @if ($title) <p class="muted">{{ $title }}</p> @endif
    </div>
@endsection

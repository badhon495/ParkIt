@extends('layouts.app')
@php
    [$heading, $help] = match ($exception->getStatusCode()) {
        403 => ['This page is for another kind of account', session('user_type') === 'user'
            ? 'To list a garage, sign out and create a garage owner account.'
            : 'You are signed in as '.session('user_name').', and this account cannot open it.'],
        404 => ['We cannot find that page', 'The link may be old, or the garage or booking may have been deleted.'],
        413 => ['Those photos are too large to send', 'Go back and choose fewer or smaller ones, up to 5 MB each.'],
        419 => ['This page was open too long', 'Nothing was saved. Go back, reload the page and send it again.'],
        429 => ['Too many tries', 'Wait a minute, then try again.'],
        default => ['That did not work', 'Go back and try again.'],
    };
@endphp
@section('title', $heading)
@section('content')
    <div class="wrap narrow page">
        <h1>{{ $heading }}</h1>
        <p style="margin-block: 1rem 2rem">{{ $help }}</p>
        <a class="button" href="/find-parking">Find parking</a>
    </div>
@endsection

@extends('layouts.app')
@section('title', 'Confirm your email')
@section('content')
    <div class="wrap narrow page">
        <h1>Confirm your email</h1>
        <p style="margin-block: 1rem 2rem">We sent a link to <strong>{{ session('user_email') }}</strong>. Open it within 24 hours to start using your account. If it is not there, look in your spam folder.</p>
        <form class="form" method="POST" action="{{ route('verification.send') }}" style="margin-bottom: 1.5rem">
            @csrf
            <button class="button">Send the link again</button>
        </form>
        <p>Wrong address? <a href="/profile/edit">Change your email</a></p>
    </div>
@endsection

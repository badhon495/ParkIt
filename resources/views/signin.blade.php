@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
    <div class="wrap narrow page">
        <h1>Sign in</h1>
        <form class="form" method="POST" action="/signin" style="margin-block: 1.5rem">
            @csrf
            <x-field name="login" label="Email or phone number" autocomplete="username" required />
            <x-field name="password" label="Password" type="password" autocomplete="current-password" data-reveal required />
            <button class="button">Sign in</button>
        </form>
        @if (config('services.google.client_id'))<p><a href="{{ route('google.login') }}">Sign in with Google</a></p>@endif
        <p><a href="/forgot-password">Forgot your password?</a></p>
        <p style="margin-top: 1.5rem">New here? <a href="/signup">Create an account</a></p>
    </div>
@endsection

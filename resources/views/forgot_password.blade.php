@extends('layouts.app')
@section('title', 'Reset your password')
@section('content')
    <div class="wrap narrow page">
        <h1>Reset your password</h1>
        <p style="margin-top: 0.75rem">Enter your account email and we will send you a link to choose a new password.</p>
        <form class="form" method="POST" action="/forgot-password" style="margin-top: 1.5rem">
            @csrf
            <x-field name="email" label="Email" type="email" autocomplete="email" required />
            <button class="button">Send reset link</button>
        </form>
    </div>
@endsection

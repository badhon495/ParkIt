@extends('layouts.app')
@section('title', 'Choose a new password')
@section('content')
    <div class="wrap narrow page">
        <h1>Choose a new password</h1>
        <form class="form" method="POST" action="{{ route('password.update') }}" style="margin-top: 1.5rem">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-field name="email" label="Email" type="email" :value="$email" autocomplete="email" required />
            <x-field name="password" label="New password" type="password" autocomplete="new-password" hint="At least 8 characters" minlength="8" required />
            <x-field name="password_confirmation" label="New password again" type="password" autocomplete="new-password" required />
            <button class="button">Change password</button>
        </form>
    </div>
@endsection

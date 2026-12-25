@extends('layouts.app')
@section('title', 'Create an account')
@section('content')
    <div class="wrap narrow page">
        <h1>Create an account</h1>
        <form class="form" method="POST" action="/signup" style="margin-block: 1.5rem">
            @csrf
            <fieldset>
                <legend class="legend">What brings you here?</legend>
                <div class="choice">
                    <label><input type="radio" name="type" value="user" required @checked(old('type') === 'user')> I need parking</label>
                    <label><input type="radio" name="type" value="owner" required @checked(old('type') === 'owner')> I have a garage</label>
                </div>
                @error('type')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <x-field name="name" label="Name" autocomplete="name" maxlength="100" required />
            <x-field name="phone" label="Phone" type="tel" autocomplete="tel" maxlength="20" required />
            <x-field name="email" label="Email" type="email" autocomplete="email" maxlength="255" required />
            <x-field name="password" label="Password" type="password" autocomplete="new-password" hint="At least 8 characters" minlength="8" required />
            <x-field name="password_confirmation" label="Password again" type="password" autocomplete="new-password" required />
            <button class="button">Create account</button>
        </form>
        <p>Already have an account? <a href="/signin">Sign in</a></p>
    </div>
@endsection

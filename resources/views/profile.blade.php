@extends('layouts.app')
@section('title', 'Profile')
@section('content')
    <div class="wrap narrow page">
        <h1>{{ session('user_name') }}</h1>
        <dl class="facts" style="margin-block: 1.5rem 2rem">
            <dt>Phone</dt><dd>{{ session('user_phone') ?: 'Not set' }}</dd>
            <dt>Email</dt><dd>{{ session('user_email') }}</dd>
            <dt>Account</dt><dd>{{ ['owner' => 'Garage owner', 'admin' => 'Admin'][session('user_type')] ?? 'Driver' }}</dd>
        </dl>
        <a class="button" href="/profile/edit">Edit profile</a>
        @if (session('user_type') !== 'admin')
        <section class="section" style="margin-top: 3rem">
            <h2>Delete account</h2>
            <p>{{ session('user_type') === 'owner' ? 'Your garages leave the site, and we delete your documents, photos and bank details.' : 'Paid bookings stay on record for the garage owner, without your name, phone or vehicle.' }}</p>
            <form method="POST" action="{{ route('profile.delete') }}" data-confirm="Delete your account? This cannot be undone.">
                @csrf
                <button class="button is-danger">Delete account</button>
            </form>
        </section>
        @endif
    </div>
@endsection

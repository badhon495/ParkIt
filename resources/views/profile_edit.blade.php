@extends('layouts.app')
@section('title', 'Edit profile')
@section('content')
    @php $admin_user ??= null; @endphp
    <div class="wrap narrow page">
        <h1>{{ $admin_user ? "Edit $admin_user->name" : 'Edit profile' }}</h1>
        <form class="form" method="POST" style="margin-top: 1.5rem">
            @csrf
            <x-field name="name" label="Name" :value="$admin_user->name ?? session('user_name')" maxlength="100" required />
            <x-field name="phone" label="Phone" type="tel" :value="$admin_user ? $admin_user->phone : session('user_phone')" maxlength="20" required />
            <x-field name="email" label="Email" type="email" :value="$admin_user->email ?? session('user_email')" maxlength="255" required />
            @if ($admin_user)
                <x-field name="type" label="Role" :value="$admin_user->type" :options="['user' => 'Driver', 'owner' => 'Garage owner', 'admin' => 'Admin']" required />
            @endif
            <section class="section">
                <h2>Change password</h2>
                <p class="muted">Leave these empty to keep the current one.</p>
                @unless ($admin_user)
                    <x-field name="current_password" label="Current password" type="password" autocomplete="current-password" />
                @endunless
                <x-field name="new_password" label="New password" type="password" autocomplete="new-password" hint="At least 8 characters" />
                <x-field name="new_password_confirmation" label="New password again" type="password" autocomplete="new-password" />
            </section>
            <button class="button">Save profile</button>
        </form>
        @if ($admin_user && $admin_user->id != session('user_id'))
            <form class="section" style="margin-top: 3rem; justify-items: start" method="POST" action="{{ route('admin.users.suspend', $admin_user->id) }}">
                @csrf
                <p>{{ $admin_user->suspended_at ? 'This person is suspended. They can only see and cancel their own bookings.' : 'A suspended person can only see and cancel their own bookings, and drivers cannot find their garages. Nothing is deleted.' }}</p>
                <button class="button is-plain">{{ $admin_user->suspended_at ? 'Lift suspension' : 'Suspend user' }}</button>
            </form>
            <form class="section" style="margin-top: 3rem; justify-items: start" method="POST" action="{{ route('admin.users.delete', $admin_user->id) }}" data-confirm="Delete this user? Their documents and photos are deleted too. Paid bookings stay on record without their details. This cannot be undone.">
                @csrf
                <button class="button is-danger">Delete user</button>
            </form>
        @endif
    </div>
@endsection

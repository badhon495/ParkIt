@extends('layouts.app')
@section('title', 'Users')
@section('content')
    <div class="wrap page">
        <div class="page-head"><h1>Users</h1></div>
        <form class="search">
            <x-field name="search_id" label="User ID" :value="request('search_id')" inputmode="numeric" />
            <button class="button">Search</button>
            @if (request()->filled('search_id'))<a class="button is-plain" href="{{ url()->current() }}">Clear</a>@endif
        </form>
        @if ($users->total() === 0)
            <p class="empty">No users found.</p>
        @else
            <div class="table" tabindex="0" role="region" aria-label="Users">
                <table>
                    <thead><tr><th>ID</th><th>Name</th><th>Role</th><th>Email</th><th>Phone</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr>
                                <td data-label="ID">{{ $user->id }}</td>
                                <td data-label="Name">{{ $user->name }}</td>
                                <td data-label="Role">{{ ['user' => 'Driver', 'owner' => 'Garage owner', 'admin' => 'Admin'][$user->type] ?? $user->type }}@if ($user->suspended_at)<br><strong>Suspended</strong>@endif</td>
                                <td data-label="Email">{{ $user->email }}</td>
                                <td data-label="Phone">{{ $user->phone }}</td>
                                <td><a href="/admin/users/{{ $user->id }}/edit">Edit<span class="sr-only"> {{ $user->name }}</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $users->links() }}
        @endif
    </div>
@endsection

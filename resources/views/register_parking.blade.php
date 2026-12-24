@extends('layouts.app')
@section('title', 'List a garage')
@section('content')
    <div class="wrap page" style="max-width: 56rem">
        <h1>List a garage</h1>
        <p class="muted" style="margin-block: 0.75rem 2rem">Listed under {{ session('user_name') }}, {{ session('user_phone') }}. <a href="/profile/edit">Change contact details</a></p>
        @include('partials.parking_form', ['garage' => null])
    </div>
@endsection

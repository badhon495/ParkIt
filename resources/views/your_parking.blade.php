@extends('layouts.app')
@section('title', 'Your garages')
@section('content')
    <div class="wrap page">
        <div class="page-head">
            <h1>Your garages</h1>
            <a class="button" href="/register-parking">List a garage</a>
        </div>
        @if ($garages->total() === 0 && ! request()->filled('search_value'))
            <p class="empty">You have not listed a garage yet. List one to start taking bookings.</p>
        @else
            @include('partials.garage_search', ['fields' => ['garage_id' => 'Garage ID', 'area' => 'Area', 'division' => 'Division']])
            @if ($garages->total() === 0)
                <p class="empty">None of your garages match that search.</p>
            @else
                <ul class="results">
                    @foreach ($garages as $garage)
                        <li class="result">
                            <x-garage-photo :images="$garage->images" />
                            <div>
                                <h2>{{ config("parkit.areas.$garage->area", $garage->area) }}</h2>
                                <p class="muted">Garage {{ $garage->garage_id }}{{ $garage->location ? ", $garage->location" : '' }}</p>
                            </div>
                            <div class="hours">
                                @if ($garage->rejected_reason)
                                    <p><strong>Not on the site:</strong> {{ $garage->rejected_reason }} Edit the garage to ask again.</p>
                                @elseif (! $garage->approved)<p><strong>Waiting for approval.</strong> Drivers cannot see it yet.</p>@endif
                                <x-rating :rating="$ratings[$garage->garage_id] ?? null" />
                                <p>@include('partials.features')</p>
                                <p class="muted">Open {{ \App\Support\Hours::label($garage->slots) }}</p>
                            </div>
                            <p class="price">৳{{ $garage->rent + 0 }} an hour</p>
                            <a class="button is-plain" href="/edit-parking/{{ $garage->garage_id }}">Edit<span class="sr-only"> garage {{ $garage->garage_id }}</span></a>
                        </li>
                    @endforeach
                </ul>
                {{ $garages->links() }}
            @endif
        @endif
    </div>
@endsection

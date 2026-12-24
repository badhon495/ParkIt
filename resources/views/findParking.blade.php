@extends('layouts.app')
@section('title', 'Find parking')
@section('content')
    <div class="wrap page">
        <h1>Find parking</h1>
        <form class="filters" style="margin-block: 1.5rem 2.5rem">
            <x-field name="division" label="Division" :value="$filters['division'] ?? ''" :options="config('parkit.divisions')" empty="Any" />
            <x-field name="area" label="Area" :value="$filters['area'] ?? ''" :options="config('parkit.areas_by_division')" empty="Any" />
            <x-field name="price_range" label="Rent per hour" :value="$filters['price_range'] ?? ''" :options="array_map(fn ($range) => $range[0], \App\Http\Controllers\FindParkingController::PRICE_RANGES)" empty="Any" />
            <x-field name="place_type" label="Place" :value="$filters['place_type'] ?? ''" :options="config('parkit.place_types')" empty="Any" />
            <x-field name="guard" label="Guard" :value="$filters['guard'] ?? ''" :options="['1' => 'Yes', '0' => 'No']" empty="Any" />
            <x-field name="cc_camera" label="CC camera" :value="$filters['cc_camera'] ?? ''" :options="['1' => 'Yes', '0' => 'No']" empty="Any" />
            <button class="button">Search</button>
        </form>

        @if ($garages->total() === 0)
            <div class="empty">
                <p>No garages match {{ $filters ? 'these filters' : 'yet' }}.</p>
                @if ($filters)<a class="button is-plain" href="/find-parking">Clear filters</a>@endif
            </div>
        @else
            <p role="status">{{ $garages->total() }} {{ Str::plural('garage', $garages->total()) }}</p>
            <ul class="results">
                @foreach ($garages as $garage)
                    <li class="result">
                        <x-garage-photo :images="$garage->images" />
                        <div>
                            <h2>{{ config("parkit.areas.$garage->area", $garage->area) }}</h2>
                            <p class="muted">{{ $garage->division }}, {{ $garage->parking_type }}</p>
                        </div>
                        <div class="hours">
                            <p>@include('partials.features')</p>
                            <p class="muted">Open {{ \App\Support\Hours::label($garage->slots) }}</p>
                        </div>
                        <p class="price">৳{{ $garage->rent + 0 }} an hour</p>
                        <a class="button" href="/booking-details/{{ $garage->garage_id }}">Book<span class="sr-only"> garage {{ $garage->garage_id }} in {{ $garage->area }}</span></a>
                    </li>
                @endforeach
            </ul>
            {{ $garages->links() }}
        @endif
    </div>
@endsection

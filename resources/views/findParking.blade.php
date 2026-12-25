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
            <x-field name="date" label="Date" type="date" :value="$filters['date'] ?? ''" min="{{ today()->toDateString() }}" max="{{ today()->addYear()->toDateString() }}" />
            <x-field name="from" label="From" :value="$filters['from'] ?? ''" :options="array_map(fn ($hour) => sprintf('%02d:00', $hour), range(0, 23))" empty="Any time" />
            <x-field name="to" label="Until" :value="$filters['to'] ?? ''" :options="array_combine(range(1, 24), array_map(fn ($hour) => sprintf('%02d:00', $hour), range(1, 24)))" empty="One hour" />
            <button class="button">Search</button>
        </form>

        @if ($garages->total() === 0)
            <div class="empty">
                <p>No garages match {{ $filters ? 'these filters' : 'yet' }}.</p>
                @if ($filters)<a class="button is-plain" href="/find-parking">Clear filters</a>@endif
            </div>
        @else
            <p role="status">{{ $garages->total() }} {{ Str::plural('garage', $garages->total()) }}@if ($time['hours']) {{ $time['date'] ? 'free' : 'open' }} {{ \App\Support\Hours::label(json_encode($time['hours'])) }}@endif{{ $time['date'] ? ' on '.\Illuminate\Support\Carbon::parse($time['date'])->format('D j M') : '' }}</p>
            <ul class="results">
                @foreach ($garages as $garage)
                    <li class="result">
                        <x-garage-photo :images="$garage->images" />
                        <div>
                            <h2>{{ config("parkit.areas.$garage->area", $garage->area) }}</h2>
                            <p class="muted">{{ $garage->division }}, {{ $garage->parking_type }}</p>
                            <x-rating :rating="$ratings[$garage->garage_id] ?? null" />
                        </div>
                        <div class="hours">
                            <p>@include('partials.features')</p>
                            <p class="muted">Open {{ \App\Support\Hours::label($garage->slots) }}</p>
                        </div>
                        <p class="price">
                            @if ($time['date'] && $time['hours'])
                                ৳{{ \App\Support\Garage::total($garage, $time['date'], $time['hours']) }} for {{ count($time['hours']) }} {{ Str::plural('hour', count($time['hours'])) }}
                            @else
                                ৳{{ $garage->rent + 0 }} an hour
                            @endif
                        </p>
                        <a class="button" href="{{ route('booking-details', ['garage_id' => $garage->garage_id, ...Arr::only($filters, ['date', 'from', 'to'])]) }}">Book<span class="sr-only"> garage {{ $garage->garage_id }} in {{ $garage->area }}</span></a>
                    </li>
                @endforeach
            </ul>
            {{ $garages->links() }}
        @endif
    </div>
@endsection

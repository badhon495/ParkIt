@extends('layouts.app')
@section('title', 'Book a garage')
@section('content')
    @php $images = json_decode($garage->images ?? '[]', true) ?: []; @endphp
    <div class="wrap page">
        <div class="page-head">
            <h1>{{ config("parkit.areas.$garage->area", $garage->area) }}, {{ $garage->division }}</h1>
            <div>
                <p class="total">৳{{ $garage->rent + 0 }} an hour</p>
                @if ($other = \App\Support\Garage::otherPrices($garage))<p class="muted">{{ $other }}</p>@endif
                <x-rating :rating="$rating" />
            </div>
        </div>
        <div class="booking">
            <div>
                <div class="photos">
                    @forelse ($images as $image)
                        <a href="{{ \App\Support\Photos::url($image) }}"><img class="photo" src="{{ \App\Support\Photos::url($image) }}" alt="Garage photo {{ $loop->iteration }}" width="400" height="300" @if (! $loop->first) loading="lazy" @endif decoding="async"></a>
                    @empty
                        <x-garage-photo :images="null" />
                    @endforelse
                </div>
                <dl class="facts">
                    <dt>Address</dt><dd>{{ $garage->location ?: 'Not given. You get the owner’s phone number with your booking.' }}</dd>
                    <dt>Owner</dt><dd>{{ $owner->name }}</dd>
                    <dt>Place</dt><dd>{{ ucfirst($garage->parking_type) }}, {{ $garage->indoor }}</dd>
                    <dt>CC camera</dt><dd>{{ $garage->camera ? 'Yes' : 'No' }}</dd>
                    <dt>Guard</dt><dd>{{ $garage->guard ? 'Yes' : 'No' }}</dd>
                    <dt>Open</dt><dd>{{ ucfirst(\App\Support\Hours::label($garage->slots)) }}</dd>
                </dl>
                @if ($garage->latitude !== null)<x-map :garage="$garage" />@endif
                @if ($directions = \App\Support\Garage::directions($garage))
                    <p style="margin-top: 1rem"><a href="{{ $directions }}" target="_blank" rel="noopener">Directions in Google Maps</a></p>
                @endif
                <section class="section" style="margin-top: 2rem">
                    <h2>Reviews</h2>
                    @include('partials.review_list')
                </section>
            </div>

            <form class="form" method="POST" action="{{ route('booking-details.store', $garage->garage_id) }}"
                data-booking="{{ json_encode(['taken' => (object) $takenHours->all(), 'closed' => $closedDays, 'rent' => (float) $garage->rent, 'weekend' => (float) ($garage->weekend_rent ?? $garage->rent), 'peak' => (float) $garage->peak_rent, 'peakFrom' => $garage->peak_from, 'peakTo' => $garage->peak_to, 'today' => today()->toDateString(), 'hour' => now()->hour]) }}">
                @csrf
                <x-field name="booking_date" label="Date" type="date" :value="$chosen['date']" min="{{ $firstDate }}" max="{{ today()->addYear()->toDateString() }}" required />
                <x-hours name="booking_slots" legend="Hours" :open="\App\Support\Hours::list($garage->slots)" :selected="$chosen['hours']"
                    hint="Each bay is one hour, so 08 means 08:00 to 09:00. A parked car means the hour is taken, and stripes mean the garage is closed." />
                <div class="columns">
                    <x-field name="driver_name" label="Driver’s name" :value="$again->driver_name ?? session('user_name')" autocomplete="name" maxlength="100" required />
                    <x-field name="driver_phone" label="Driver’s phone" type="tel" :value="$again->driver_phone ?? session('user_phone')" autocomplete="tel" maxlength="20" required />
                </div>
                <section class="section">
                    <h2>Car details</h2>
                    <div class="columns">
                        <x-field name="vehicle_type" label="Vehicle" :value="$again?->vehicle_type" :options="config('parkit.vehicle_types')" required />
                        <x-field name="vehicle_model" label="Car model" :value="$again?->vehicle_model" hint="Like Toyota Axio. Leave empty for a bike or bicycle" maxlength="100" />
                    </div>
                    <x-field name="vehicle_details" label="Color and plate number" :value="$again?->vehicle_details" hint="So the owner can recognize it" maxlength="255" required />
                </section>
                <p class="muted">Your hours are held for {{ config('parkit.hold_minutes') }} minutes while you pay.</p>
                <div class="checkout">
                    <p class="total" data-total aria-live="polite"></p>
                    <button class="button">Book these hours</button>
                </div>
            </form>
        </div>
    </div>
@endsection

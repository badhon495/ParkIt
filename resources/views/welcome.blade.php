@extends('layouts.app')
@section('title', 'Park by the hour in Dhaka')
@section('content')
    <section class="hero">
        <div class="wrap">
            <h1>Park by the hour, off the street</h1>
            <p>Book a private garage in Dhaka or Chittagong for just the hours you need.</p>
            <form class="filters" action="/find-parking">
                <x-field name="division" label="Division" :options="config('parkit.divisions')" empty="Any division" />
                <x-field name="area" label="Area" :options="config('parkit.areas_by_division')" empty="Any area" />
                <button class="button is-yellow">Find parking</button>
            </form>
        </div>
    </section>

    {{-- One car park: parked cars above, the lane, then the garages facing them. --}}
    <section class="lot">
        <div class="wrap">
            <div class="parked" aria-hidden="true">
                @for ($i = 0; $i < 9; $i++)<span></span>@endfor
            </div>
            @if ($garages->isNotEmpty())
                <h2>Newest garages</h2>
                <div class="lot-row" style="--spots: {{ $garages->count() }}">
                    @foreach ($garages as $garage)
                        <article class="spot">
                            <x-garage-photo :images="$garage->images" />
                            <div>
                                <h3>{{ config("parkit.areas.$garage->area", $garage->area) }}</h3>
                                <p>@include('partials.features')</p>
                            </div>
                            <div>
                                <p class="price">৳{{ $garage->rent + 0 }} an hour</p>
                                <a href="/booking-details/{{ $garage->garage_id }}">See free hours<span class="sr-only"> in {{ $garage->area }}</span></a>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="wrap page centered">
        <h2>How booking works</h2>
        <ol class="steps">
            <li>Find a garage near where you are going and choose a date.</li>
            <li>Pick the hours you need. The total updates as you choose.</li>
            <li>Pay online within {{ config('parkit.hold_minutes') }} minutes to keep them.</li>
        </ol>
    </section>

    <section class="wrap page centered">
        <h2>What drivers say</h2>
        <p class="muted">Sample reviews, written for this demo.</p>
        <div class="reviews">
            @foreach ([
                ['Sakib', 'Mohakhali', 'I had a hospital visit and no idea where to leave the car. Booked two hours on my phone and drove straight in.'],
                ['Lamia', 'Badda', 'The guard already had my plate number when I arrived. I could see the free hours before paying, so there was no phoning around.'],
                ['Noyon', 'Adabor', 'I park my bike here on market days. The address was easy to find.'],
            ] as [$name, $area, $text])
                <figure>
                    <blockquote>{{ $text }}</blockquote>
                    <figcaption>{{ $name }}, parked in {{ $area }}</figcaption>
                </figure>
            @endforeach
        </div>
    </section>

    @unless (session('user_id'))
        <section class="hero is-closing">
            <div class="wrap">
                <h2>Rent out your empty garage</h2>
                <p>Set your own hourly rent and choose the hours it is open. You see every booking on your dashboard.</p>
                <a class="button is-yellow" href="/register-parking">List a garage</a>
            </div>
        </section>
    @endunless
@endsection

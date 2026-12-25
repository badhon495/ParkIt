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
                                <x-rating :rating="$ratings[$garage->garage_id] ?? null" />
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

    <section class="how">
        <div class="wrap">
            <h2>How booking works</h2>
            <ol class="steps">
                <li>
                    <div class="scene is-find" aria-hidden="true"><span></span><span>P</span><span></span></div>
                    <h3>Find a garage</h3>
                    <p>Search near where you are going and choose a date.</p>
                </li>
                <li>
                    <div class="scene is-hours" aria-hidden="true">
                        @foreach (['08', '09', '10', '11', '12', '13'] as $hour)<span>{{ $hour }}</span>@endforeach
                    </div>
                    <h3>Pick your hours</h3>
                    <p>Tap the hours you need. The total updates as you choose.</p>
                </li>
                <li>
                    <div class="scene is-paid" aria-hidden="true"><p>10:00–12:00 <b>৳240</b> <span>Paid</span></p></div>
                    <h3>Pay to keep them</h3>
                    <p>Pay online within {{ config('parkit.hold_minutes') }} minutes and the space is yours.</p>
                </li>
            </ol>
        </div>
    </section>

    @if ($reviews->isNotEmpty())
        <section class="said">
            <div class="wrap">
                <h2>What drivers say</h2>
                <div class="reviews">
                    @foreach ($reviews as $review)
                        <figure>
                            <blockquote>
                                <span class="stars" aria-hidden="true">{{ str_repeat('★', $review->rating) }}</span><span class="sr-only">{{ $review->rating }} of 5.</span>
                                {{ Str::limit($review->comment, 160) }}
                            </blockquote>
                            <figcaption><b>{{ $review->driver_name }}</b> parked in <strong>{{ config("parkit.areas.$review->area", $review->area) }}</strong></figcaption>
                        </figure>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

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

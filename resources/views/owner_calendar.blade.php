@extends('layouts.app')
@section('title', 'Calendar')
@section('content')
    <div class="wrap page">
        <div class="page-head"><h1>Calendar</h1></div>
        @if (! $garage)
            <div class="empty">
                <p>You have not listed a garage yet.</p>
                <a class="button" href="/register-parking">List a garage</a>
            </div>
        @else
            @php
                $link = fn ($date) => route('owner.calendar', ['garage' => $garage->garage_id, 'week' => $date->toDateString()]);
                $date = fn ($day) => \Illuminate\Support\Carbon::parse($day);
            @endphp
            @if ($garages->count() > 1)
                <form class="search">
                    <input type="hidden" name="week" value="{{ $week->toDateString() }}">
                    <x-field name="garage" label="Garage" :value="$garage->garage_id" :options="$garages->map(fn ($garage) => config('parkit.areas.'.$garage->area, $garage->area).($garage->location ? ', '.$garage->location : ''))->all()" empty="Choose one" />
                    <button class="button">Show</button>
                </form>
            @endif
            <nav class="week-nav" aria-label="Weeks">
                <a class="button is-plain" href="{{ $link($week->copy()->subWeek()) }}">Earlier</a>
                <h2>{{ $week->format('j M') }} to {{ $week->copy()->addDays(6)->format('j M Y') }}</h2>
                <a class="button is-plain" href="{{ $link($week->copy()->addWeek()) }}">Later</a>
            </nav>
            <table class="week">
                <thead>
                    <tr><th><span class="sr-only">Hour</span></th>@foreach ($days as $day)<th scope="col" @if ($day === today()->toDateString()) aria-current="date" @endif>{{ $date($day)->format('D') }}<br>{{ $date($day)->format('j') }}</th>@endforeach</tr>
                </thead>
                <tbody>
                    @foreach ($hours as $hour)
                        <tr>
                            <th scope="row">{{ sprintf('%02d', $hour) }}</th>
                            @foreach ($days as $day)
                                @php
                                    $booking = $booked[$day][$hour] ?? null;
                                    $state = $booking ? ($booking->trxn ? 'paid' : 'held') : ($closed->contains($day) || ! in_array($hour, $open, true) ? 'closed' : 'free');
                                @endphp
                                <td class="is-{{ $state }}" @if ($booking) title="{{ $booking->driver_name }}, {{ $booking->driver_phone }}" @endif>{{ ucfirst($state) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="hint" style="margin-top: 0.75rem">Paid and held hours are booked. A held hour is free again if the driver does not pay in {{ config('parkit.hold_minutes') }} minutes. See who is coming on your <a href="{{ route('owner.dashboard', ['garage' => $garage->garage_id]) }}">dashboard</a>.</p>

            <section class="section" style="margin-top: 2.5rem">
                <h2>Close for a day or more</h2>
                <form class="search" method="POST" action="{{ route('owner.close', $garage->garage_id) }}" style="margin: 0">
                    @csrf
                    <x-field name="from" label="First day" type="date" min="{{ today()->toDateString() }}" max="{{ today()->addYear()->toDateString() }}" required />
                    <x-field name="to" label="Last day" type="date" min="{{ today()->toDateString() }}" optional />
                    <button class="button">Close these days</button>
                </form>
                @if ($closed->filter(fn ($day) => $day >= today()->toDateString())->isNotEmpty())
                    <ul class="closed-days">
                        @foreach ($closed->filter(fn ($day) => $day >= today()->toDateString()) as $day)
                            <li>
                                <form method="POST" action="{{ route('owner.open', $garage->garage_id) }}">
                                    @csrf
                                    <input type="hidden" name="date" value="{{ $day }}">
                                    Closed {{ $date($day)->format('D j M Y') }} <button class="button is-plain">Open again<span class="sr-only"> on {{ $date($day)->format('j M') }}</span></button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif
    </div>
@endsection

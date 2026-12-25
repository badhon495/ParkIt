@extends('layouts.app')
@section('title', 'Dashboard')
@php
    $name = fn ($garage) => config("parkit.areas.$garage->area", $garage->area).($garage->location ? ", $garage->location" : '');
    $taka = fn ($amount) => '৳'.number_format($amount, 2);
@endphp
@section('content')
    <div class="wrap page">
        <div class="page-head">
            <h1>Dashboard</h1>
            @if ($months ?? null)@if ($months->isNotEmpty())<a class="button is-plain" href="{{ route('owner.download') }}">Download as a spreadsheet</a>@endif @endif
        </div>
        @if ($garages->count() > 1)
            <form class="search">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <x-field name="garage" label="Garage" :value="$garageId" :options="$garages->map($name)->all()" empty="All garages" />
                <button class="button">Show</button>
            </form>
        @endif
        <dl class="sums">
            @foreach ($sums as $label => $sum)
                <div><dt>{{ $label }}</dt><dd>{{ $taka($sum) }}</dd></div>
            @endforeach
        </dl>
        <p class="hint">A paid booking counts as earned the day after it happens, once the driver can no longer cancel it. These sums are your part, after ParkIt’s {{ config('parkit.commission') }}%.</p>
        <nav class="tabs" aria-label="Bookings and earnings">
            @foreach (\App\Http\Controllers\EarningsController::TABS as $key => $label)
                <a href="{{ route('owner.dashboard', array_filter(['tab' => $key, 'garage' => $garageId])) }}" @if ($key === $tab) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @if ($tab === 'earnings')
            @if ($months->isEmpty())
                <p class="empty">Nothing earned yet. Months and garages show up here after the first paid booking has happened.</p>
            @else
                <section class="report">
                    <h2>By month</h2>
                    <table>
                        <thead><tr><th>Month</th><th class="number">Bookings</th><th class="number">Earned</th></tr></thead>
                        <tbody>
                            @foreach ($months as $month => $row)
                                <tr>
                                    <td data-label="Month"><strong>{{ \Illuminate\Support\Carbon::parse("$month-01")->format('F Y') }}</strong></td>
                                    <td data-label="Bookings" class="number">{{ $row['bookings'] }}</td>
                                    <td data-label="Earned" class="number">{{ $taka($row['earned']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
                <section class="report">
                    <h2>By garage</h2>
                    <table>
                        <thead><tr><th>Garage</th><th class="number">Bookings</th><th class="number">Earned</th><th class="number">Not sent yet</th></tr></thead>
                        <tbody>
                            @foreach ($perGarage as $row)
                                <tr>
                                    <td data-label="Garage"><strong>{{ $name($garages[$row->garage_id]) }}</strong></td>
                                    <td data-label="Bookings" class="number">{{ $row->bookings }}</td>
                                    <td data-label="Earned" class="number">{{ $taka($row->earned) }}</td>
                                    <td data-label="Not sent yet" class="number">{{ $taka($row->due) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
                <section class="report">
                    <h2>Payments to you</h2>
                    @if ($payouts->isEmpty())
                        <p class="empty">ParkIt has not sent you a payment yet.</p>
                    @else
                        <table>
                            <thead><tr><th>Date</th><th>Reference</th><th class="number">Bookings</th><th class="number">Amount</th></tr></thead>
                            <tbody>
                                @foreach ($payouts as $payout)
                                    <tr>
                                        <td data-label="Date"><strong>{{ \Illuminate\Support\Carbon::parse($payout->paid_out_at)->format('D j M Y') }}</strong></td>
                                        <td data-label="Reference">{{ $payout->payout_ref }}</td>
                                        <td data-label="Bookings" class="number">{{ $payout->bookings }}</td>
                                        <td data-label="Amount" class="number">{{ $taka($payout->amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            @endif
        @elseif ($bookings->total() === 0)
            <div class="empty">
                <p>{{ ['upcoming' => 'No upcoming bookings. New ones show up here as soon as they are made.', 'past' => 'No paid bookings have happened yet.', 'ended' => 'No cancelled or unpaid bookings.'][$tab] }}</p>
                @if ($garages->isEmpty())<a class="button" href="/register-parking">List a garage</a>@endif
            </div>
        @else
            <div class="table" tabindex="0" role="region" aria-label="Bookings">
                <table>
                    <thead><tr><th>Date and hours</th><th>Garage</th><th>Driver</th><th>Vehicle</th><th>Payment</th><th class="number">Total</th></tr></thead>
                    <tbody>
                        @foreach ($bookings as $booking)
                            <tr>
                                <td data-label="Date and hours" class="nowrap"><strong>{{ \Illuminate\Support\Carbon::parse($booking->booking_date)->format('D j M Y') }}</strong><br>{{ \App\Support\Hours::label($booking->booked_slots) }}</td>
                                <td data-label="Garage">{{ config("parkit.areas.$booking->area", $booking->area) }}<br>{{ $booking->location }}</td>
                                <td data-label="Driver">{{ $booking->driver_name }}@if ($booking->driver_phone)<br><a href="tel:{{ $booking->driver_phone }}">{{ $booking->driver_phone }}</a>@endif</td>
                                <td data-label="Vehicle">{{ implode(', ', array_filter([$booking->vehicle_type, $booking->vehicle_model])) }}<br>{{ $booking->vehicle_details }}</td>
                                <td data-label="Payment">{{ $booking->trxn ? "Paid, $booking->trxn" : ($booking->cancelled_at ? 'Cancelled by the driver' : (\App\Support\Booking::expired($booking) ? 'Not paid, hold ended' : 'Not paid yet')) }}
                                    @if ($booking->paid_out_at)<br>Sent to you {{ \Illuminate\Support\Carbon::parse($booking->paid_out_at)->format('j M Y') }}@elseif ($tab === 'past')<br>Not sent to you yet @endif</td>
                                <td data-label="Total" class="number">{{ $taka($booking->total_cost) }}@if ($booking->commission > 0)<br><span class="hint">You get {{ $taka($booking->total_cost - $booking->commission) }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $bookings->links() }}
        @endif
    </div>
@endsection

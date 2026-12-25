@extends('layouts.app')
@section('title', 'Bookings')
@section('content')
    <div class="wrap page">
        <div class="page-head"><h1>Bookings</h1></div>
        <form class="search">
            <x-field name="search_id" label="Booking ID" :value="request('search_id')" inputmode="numeric" />
            <button class="button">Search</button>
            @if (request()->filled('search_id'))<a class="button is-plain" href="{{ url()->current() }}">Clear</a>@endif
        </form>
        @if (request()->boolean('attention'))
            <p class="notice">Only bookings with a refund due or a high-risk payment to check. <a href="/admin/bookings">Show all</a></p>
        @elseif ($attention)
            <p class="notice is-error"><a href="/admin/bookings?attention=1">{{ $attention }} {{ Str::plural('booking', $attention) }}</a> with a refund due or a high-risk payment to check.</p>
        @endif
        @if ($bookings->total() === 0)
            <p class="empty">No bookings found.</p>
        @else
            <div class="table" tabindex="0" role="region" aria-label="Bookings">
                <table>
                    <thead><tr><th>ID</th><th>Date and hours</th><th>Garage</th><th>Driver</th><th>Vehicle</th><th class="number">Total</th><th>Transaction ID</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($bookings as $booking)
                            <tr>
                                <td data-label="ID">{{ $booking->booking_id }}</td>
                                <td data-label="Date and hours" class="nowrap">{{ \Illuminate\Support\Carbon::parse($booking->booking_date)->format('D j M Y') }}<br>{{ \App\Support\Hours::label($booking->booked_slots) }}</td>
                                <td data-label="Garage">{{ config("parkit.areas.$booking->area", $booking->area) }}<br><a href="/edit-parking/{{ $booking->garage_id }}">Garage {{ $booking->garage_id }}</a></td>
                                <td data-label="Driver">{{ $booking->driver_name }}<br>{{ $booking->driver_phone }}</td>
                                <td data-label="Vehicle">{{ implode(', ', array_filter([$booking->vehicle_type, $booking->vehicle_model])) }}</td>
                                <td data-label="Total" class="number">৳{{ number_format($booking->total_cost, 2) }}</td>
                                <td data-label="Transaction ID">@if ($booking->refund_ref)<strong>Refund due: {{ $booking->refund_ref }}</strong><br>@endif
                                    @if ($booking->risky)<strong>High risk, check it</strong><br>@endif
                                    {{ $booking->trxn ?: ($booking->cancelled_at ? 'Cancelled by the driver' : (\App\Support\Booking::expired($booking) ? 'Not paid, hold ended' : 'Not paid yet')) }}</td>
                                <td><a href="{{ route('admin.bookings.form', $booking->booking_id) }}">Edit<span class="sr-only"> booking {{ $booking->booking_id }}</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $bookings->links() }}
        @endif
    </div>
@endsection

@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
    <div class="wrap page">
        <div class="page-head">
            <h1>Bookings at your garages</h1>
            <dl class="sums">
                <div><dt>Paid by drivers</dt><dd>৳{{ number_format($paid, 2) }}</dd></div>
                <div><dt>Waiting for payment</dt><dd>৳{{ number_format($unpaid, 2) }}</dd></div>
            </dl>
        </div>
        @if ($bookings->total() === 0)
            <div class="empty">
                <p>No one has booked yet. Bookings show up here as soon as they are made.</p>
                <a class="button" href="/your-parking">See your garages</a>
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
                                <td data-label="Driver">{{ $booking->driver_name }}<br><a href="tel:{{ $booking->driver_phone }}">{{ $booking->driver_phone }}</a></td>
                                <td data-label="Vehicle">{{ implode(', ', array_filter([$booking->vehicle_type, $booking->vehicle_model])) }}<br>{{ $booking->vehicle_details }}</td>
                                <td data-label="Payment">{{ $booking->trxn ?: ($booking->cancelled_at ? 'Cancelled by the driver' : (\App\Support\Booking::expired($booking) ? 'Not paid, hold ended' : 'Not paid yet')) }}</td>
                                <td data-label="Total" class="number">৳{{ number_format($booking->total_cost, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $bookings->links() }}
        @endif
    </div>
@endsection

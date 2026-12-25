@extends('layouts.app')
@section('title', 'Your bookings')
@section('content')
    <div class="wrap page">
        <div class="page-head"><h1>Your bookings</h1></div>
        @if ($bookings->total() === 0)
            <div class="empty">
                <p>You have not booked any parking yet.</p>
                <a class="button" href="/find-parking">Find parking</a>
            </div>
        @else
            <div class="table" tabindex="0" role="region" aria-label="Your bookings">
                <table>
                    <thead><tr><th>Date and hours</th><th>Garage</th><th>Vehicle</th><th>Owner</th><th class="number">Total</th><th>Payment</th></tr></thead>
                    <tbody>
                        @foreach ($bookings as $booking)
                            <tr>
                                <td data-label="Date and hours" class="nowrap"><strong>{{ \Illuminate\Support\Carbon::parse($booking->booking_date)->format('D j M Y') }}</strong><br>{{ \App\Support\Hours::label($booking->booked_slots) }}</td>
                                <td data-label="Garage">{{ config("parkit.areas.$booking->area", $booking->area) }}, {{ $booking->division }}<br>{{ $booking->location }}</td>
                                <td data-label="Vehicle">{{ implode(', ', array_filter([$booking->vehicle_type, $booking->vehicle_model])) }}<br>{{ $booking->driver_name }}</td>
                                <td data-label="Owner">
                                    @if ($booking->garage_owner)
                                        {{ $booking->garage_owner }}<br>@if ($booking->garage_phone)<a href="tel:{{ $booking->garage_phone }}">{{ $booking->garage_phone }}</a><br>@endif<a href="mailto:{{ $booking->garage_email }}">{{ $booking->garage_email }}</a>
                                    @else
                                        Account closed
                                    @endif
                                </td>
                                <td data-label="Total" class="number">৳{{ number_format($booking->total_cost, 2) }}</td>
                                <td data-label="Payment">
                                    @if ($booking->cancelled_at)
                                        <a href="{{ route('order-confirmation', $booking->booking_id) }}">Cancelled</a><br>{{ $booking->refund_ref ? 'Refund due' : 'Refunded' }}
                                    @elseif ($booking->refund_ref)
                                        <a href="{{ route('order-confirmation', $booking->booking_id) }}">Refund due</a>@if ($booking->trxn)<br>{{ $booking->trxn }}@endif
                                    @elseif ($booking->trxn)
                                        {{ $booking->trxn }}
                                        <br><a href="{{ route('order-confirmation', $booking->booking_id) }}">{{ \App\Support\Booking::cancellable($booking) ? 'View or cancel' : (\App\Support\Booking::reviewable($booking) && ! $booking->rating ? 'Receipt and review' : 'Receipt') }}<span class="sr-only"> for booking {{ $booking->booking_id }}</span></a>
                                        <br><a href="{{ route('booking-details', ['garage_id' => $booking->garage_id, 'again' => $booking->booking_id]) }}">Book again<span class="sr-only"> like booking {{ $booking->booking_id }}</span></a>
                                    @elseif (\App\Support\Booking::over($booking))
                                        Not paid
                                    @else
                                        <a href="{{ route('order-confirmation', $booking->booking_id) }}">Pay now<span class="sr-only"> for booking {{ $booking->booking_id }}</span></a><br>
                                        {{ \App\Support\Booking::expired($booking) ? 'Hold ended' : 'Held until '.\App\Support\Booking::heldUntil($booking)->format('H:i') }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $bookings->links() }}
        @endif
    </div>
@endsection

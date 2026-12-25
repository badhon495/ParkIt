@extends('layouts.app')
@section('title', 'Edit booking')
@section('content')
    <div class="wrap narrow page">
        <h1>Edit booking {{ $booking->booking_id }}</h1>
        <p class="muted" style="margin-block: 0.75rem 2rem">{{ \Illuminate\Support\Carbon::parse($booking->booking_date)->format('D j M Y') }}, {{ \App\Support\Hours::label($booking->booked_slots) }}</p>
        <form class="form" method="POST" action="{{ route('admin.bookings.edit', $booking->booking_id) }}">
            @csrf
            <input type="hidden" name="seen" value="{{ $booking->updated_at }}">
            <x-field name="driver_name" label="Driver’s name" :value="$booking->driver_name" maxlength="100" required />
            <x-field name="driver_phone" label="Driver’s phone" type="tel" :value="$booking->driver_phone" maxlength="20" optional />
            <x-field name="owner_name" label="Booked by" :value="$booking->owner_name" maxlength="100" required />
            <x-field name="owner_phone" label="Booker’s phone" type="tel" :value="$booking->owner_phone" maxlength="20" optional />
            <x-field name="vehicle_type" label="Vehicle" :value="$booking->vehicle_type" :options="config('parkit.vehicle_types')" required />
            <x-field name="vehicle_model" label="Car model" :value="$booking->vehicle_model" maxlength="100" optional />
            <x-field name="vehicle_details" label="Color and plate number" :value="$booking->vehicle_details" maxlength="255" optional />
            <x-field name="trxn" label="Transaction ID" :value="$booking->trxn" maxlength="100" optional />
            @if ($booking->refund_ref)
                <div class="choice"><label><input type="checkbox" name="refunded" value="1"> Refund sent for payment {{ $booking->refund_ref }}</label></div>
            @endif
            @if ($booking->paid_out_at)
                <p>Sent to the garage owner on {{ \Illuminate\Support\Carbon::parse($booking->paid_out_at)->format('j M Y') }}, reference {{ $booking->payout_ref }}.</p>
                <div class="choice"><label><input type="checkbox" name="not_sent" value="1"> That was a mistake: the owner has not been sent this money</label></div>
            @endif
            @if ($booking->risky)
                <div class="choice"><label><input type="checkbox" name="checked" value="1"> I have checked this payment, which SSLCommerz marked high risk</label></div>
            @endif
            <button class="button">Save booking</button>
        </form>
        <form class="section" style="margin-top: 3rem; justify-items: start" method="POST" action="{{ route('admin.bookings.delete', $booking->booking_id) }}" data-confirm="Delete this booking? This cannot be undone.">
            @csrf
            <button class="button is-danger">Delete booking</button>
        </form>
    </div>
@endsection

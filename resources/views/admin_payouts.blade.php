@extends('layouts.app')
@section('title', 'Payouts')
@section('content')
    <div class="wrap page">
        <div class="page-head"><h1>Money to send to owners</h1></div>
        <p style="margin-bottom: 1.5rem">Send the amount by bKash or bank first, then save its reference here. Only paid bookings from before today are included, without ParkIt’s share.@unless (\App\Support\SslCommerz::enabled()) Drivers type their own transaction IDs, so open each garage’s bookings and check that the money arrived.@endunless</p>
        @if ($unchecked->isNotEmpty())
            <p class="notice is-error">Left out until you check their high-risk payments:
                @foreach ($unchecked as $id)<a href="{{ route('admin.bookings.form', $id) }}">booking {{ $id }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
        @endif
        @if ($due->total() === 0)
            <p class="empty">Every owner has been paid.</p>
        @else
            <div class="table" tabindex="0" role="region" aria-label="Money to send">
                <table>
                    <thead><tr><th>Garage</th><th>Owner</th><th>Send by</th><th>Bookings</th><th class="number">Amount</th><th>Record payment</th></tr></thead>
                    <tbody>
                        @foreach ($due as $row)
                            @php
                                $garage = $garages[$row->garage_id];
                                $error = $errors->getBag("garage$row->garage_id")->first();
                            @endphp
                            <tr>
                                <td data-label="Garage">{{ config("parkit.areas.$garage->area", $garage->area) }}<br><a href="/edit-parking/{{ $row->garage_id }}">Garage {{ $row->garage_id }}</a></td>
                                <td data-label="Owner">{{ $garage->owner_name ?? 'Account deleted' }}<br>{{ $garage->owner_phone }}</td>
                                <td data-label="Send by">{{ $garage->payment_method === 'BKash' ? 'bKash' : ($garage->payment_method ?? 'Ask the owner') }}<br>{{ $garage->bank_details }}</td>
                                <td data-label="Bookings">
                                    <details>
                                        <summary>{{ $row->bookings }}<span class="sr-only"> bookings at garage {{ $row->garage_id }}</span></summary>
                                        @foreach ($bookings[$row->garage_id] ?? [] as $booking)
                                            <p><a href="{{ route('admin.bookings.form', $booking->booking_id) }}">{{ \Illuminate\Support\Carbon::parse($booking->booking_date)->format('j M Y') }}</a>, ৳{{ round($booking->share, 2) }}<br>{{ $booking->trxn }}</p>
                                        @endforeach
                                    </details>
                                </td>
                                <td data-label="Amount" class="number"><strong>৳{{ number_format($row->amount, 2) }}</strong></td>
                                <td class="is-wide">
                                    <form class="pay" method="POST" action="{{ route('admin.payouts.pay', $row->garage_id) }}">
                                        @csrf
                                        <input type="hidden" name="amount" value="{{ $row->amount }}">
                                        <div class="field">
                                            <input name="reference" maxlength="100" required placeholder="Payment reference" aria-label="Payment reference for garage {{ $row->garage_id }}">
                                            @if ($error)<p class="error">{{ $error }}</p>@endif
                                        </div>
                                        <button class="button">Mark sent</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $due->links() }}
        @endif
    </div>
@endsection

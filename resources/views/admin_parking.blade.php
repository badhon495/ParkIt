@extends('layouts.app')
@section('title', 'Garages')
@section('content')
    <div class="wrap page">
        <div class="page-head"><h1>Garages</h1></div>
        @include('partials.garage_search', ['fields' => ['garage_id' => 'Garage ID', 'area' => 'Area', 'division' => 'Division', 'nid' => 'NID']])
        @if ($garages->total() === 0)
            <p class="empty">No garages found.</p>
        @else
            <div class="table" tabindex="0" role="region" aria-label="Garages">
                <table>
                    <thead><tr><th>ID</th><th>Area</th><th>Division</th><th>Owner</th><th>Phone</th><th>Status</th><th class="number">Rent per hour</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($garages as $garage)
                            <tr>
                                <td data-label="ID">{{ $garage->garage_id }}</td>
                                <td data-label="Area">{{ config("parkit.areas.$garage->area", $garage->area) }}</td>
                                <td data-label="Division">{{ $garage->division }}</td>
                                <td data-label="Owner">{{ $garage->owner_name ?? 'Account closed' }}</td>
                                <td data-label="Phone">{{ $garage->owner_phone }}</td>
                                <td data-label="Status">@if ($garage->approved) Approved @elseif ($garage->rejected_reason) Turned down @else <strong>Waiting for approval</strong> @endif</td>
                                <td data-label="Rent per hour" class="number">৳{{ number_format($garage->rent, 2) }}</td>
                                <td><a href="/edit-parking/{{ $garage->garage_id }}">Edit<span class="sr-only"> garage {{ $garage->garage_id }}</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $garages->links() }}
        @endif
    </div>
@endsection

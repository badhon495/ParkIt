@extends('layouts.app')
@section('title', 'Activity log')
@section('content')
    <div class="wrap page">
        <div class="page-head"><h1>Activity log</h1></div>
        @if ($entries->total() === 0)
            <p class="empty">Nothing yet. Every change an admin makes is written here.</p>
        @else
            <div class="table" tabindex="0" role="region" aria-label="Activity log">
                <table>
                    <thead><tr><th>When</th><th>Admin</th><th>What</th></tr></thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr>
                                <td data-label="When" class="nowrap">{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('j M Y, H:i') }}</td>
                                <td data-label="Admin">{{ $entry->admin_name }}</td>
                                <td data-label="What">{{ $entry->action }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $entries->links() }}
        @endif
    </div>
@endsection

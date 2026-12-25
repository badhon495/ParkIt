@extends('layouts.app')
@section('title', 'Overview')
@section('content')
    @php $most = max(1, $days->max()); @endphp
    <div class="wrap page">
        <div class="page-head">
            <h1>Overview</h1>
            <a class="button is-plain" href="{{ route('admin.log') }}">Activity log</a>
        </div>
        <h2>Waiting for you</h2>
        <ul class="tiles">
            @foreach ($waiting as [$label, $count, $link])
                <li><a class="tile {{ $count ? 'is-waiting' : '' }}" href="{{ $link }}"><strong>{{ $count }}</strong> {{ $label }}</a></li>
            @endforeach
        </ul>
        <section class="report">
            <h2>{{ now()->format('F Y') }}</h2>
            <dl class="sums" style="margin-top: 1rem">
                @foreach ($month as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        </section>
        <section class="report">
            <h2>Paid bookings, last 14 days</h2>
            <ol class="bars">
                @foreach ($days as $day => $count)
                    <li><span class="sr-only">{{ \Illuminate\Support\Carbon::parse($day)->format('j F') }}: </span><b>{{ $count }}</b><i style="height: {{ round($count / $most * 7, 2) }}rem"></i><span aria-hidden="true">{{ \Illuminate\Support\Carbon::parse($day)->format('j') }}</span></li>
                @endforeach
            </ol>
        </section>
    </div>
@endsection

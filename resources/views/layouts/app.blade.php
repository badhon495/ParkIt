<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | ParkIt</title>
    <meta name="description" content="Book a private garage by the hour in Dhaka and Chittagong, or rent out your own.">
    <meta name="theme-color" content="#0b6b43">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="preload" href="{{ Vite::asset('resources/fonts/anek-bangla-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    @php
        $links = match (session('user_type')) {
            'admin' => ['admin' => 'Home', 'admin/bookings' => 'Bookings', 'admin/users' => 'Users', 'admin/parking' => 'Garages', 'admin/payouts' => 'Payouts'],
            'owner' => ['owner/dashboard' => 'Dashboard', 'owner/calendar' => 'Calendar', 'your-parking' => 'Your garages'],
            'user' => ['find-parking' => 'Find parking', 'previous-parking' => 'Your bookings'],
            default => ['find-parking' => 'Find parking', 'register-parking' => 'List a garage', 'signin' => 'Sign in'],
        };
    @endphp
    <header class="site-header">
        <div class="wrap">
            <a href="/" class="wordmark">@include('partials.logo_mark')ParkIt</a>
            <nav class="site-nav" aria-label="Main">
                @foreach ($links as $path => $label)
                    <a href="/{{ $path }}" @if (request()->is($path)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                @if (session('user_id'))
                    <details class="account">
                        <summary>{{ session('user_name') }}</summary>
                        <div class="account-menu">
                            <a href="/profile">Profile</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button>Sign out</button>
                            </form>
                        </div>
                    </details>
                @endif
            </nav>
        </div>
    </header>
    <main>
        @if (session('success') || session('error'))
            <div class="wrap notice-wrap">
                @if (session('success'))<p class="notice" role="status">{{ session('success') }}</p>@endif
                @if (session('error'))<p class="notice is-error" role="alert">{{ session('error') }}</p>@endif
            </div>
        @endif
        @yield('content')
    </main>
    <footer class="site-footer">
        <div class="wrap">
            <p>Questions about a garage or a booking? Call <a href="tel:{{ config('parkit.support_phone') }}">{{ config('parkit.support_phone') }}</a></p>
            <p>© {{ date('Y') }} ParkIt</p>
        </div>
    </footer>
</body>
</html>

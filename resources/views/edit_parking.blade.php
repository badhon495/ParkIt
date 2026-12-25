@extends('layouts.app')
@section('title', 'Edit garage')
@section('content')
    @php $images = \App\Support\Garage::photos($garage); @endphp
    <div class="wrap page" style="max-width: 56rem">
        <h1>Edit garage {{ $garage->garage_id }}</h1>
        <p class="muted" style="margin-block: 0.75rem 2rem">
            {{ $owner ? "Listed under $owner->name, $owner->phone, $owner->email" : 'The owner’s account is closed, so drivers cannot see this garage.' }}
        </p>
        @if (session('user_type') === 'admin')
            <section class="section" style="margin-bottom: 2rem">
                <h2>Identity documents</h2>
                <p>
                    @forelse (array_filter(['nid_photo' => 'NID', 'bill_photo' => 'Utility bill', 'passport_photo' => 'Passport'], fn ($document) => $garage->$document, ARRAY_FILTER_USE_KEY) as $document => $label)
                        <a class="button is-plain" href="{{ route('admin.document', [$garage->garage_id, $document]) }}" target="_blank" rel="noopener">{{ $label }}</a>
                    @empty
                        None uploaded.
                    @endforelse
                </p>
                @if ($garage->rejected_reason)<p class="notice is-error" style="margin: 0">Turned down: {{ $garage->rejected_reason }}</p>@endif
                @unless ($garage->approved)
                    <p>Check that these documents match the garage below. Drivers cannot see it until you approve it.</p>
                    <form method="POST" action="{{ route('admin.approve', $garage->garage_id) }}">
                        @csrf
                        <button class="button">Approve garage</button>
                    </form>
                @endunless
                @unless ($garage->rejected_reason)
                    <form class="form" method="POST" action="{{ route('admin.reject', $garage->garage_id) }}">
                        @csrf
                        <x-field name="reason" label="{{ $garage->approved ? 'Take it off the site, because' : 'Or turn it down, because' }}" hint="The owner reads this and can fix it" maxlength="500" required />
                        <button class="button is-danger">{{ $garage->approved ? 'Take off the site' : 'Turn down' }}</button>
                    </form>
                @endunless
            </section>
        @elseif ($garage->rejected_reason)
            <p class="notice is-error">Not on the site: {{ $garage->rejected_reason }} Save your changes below to ask for approval again.</p>
        @endif
        @if (session('user_type') !== 'admin' && $garage->approved)
            <p class="notice">You can change rent, hours and features at any time. If you change the address, map pin, identity or payment details, or add photos, we check the garage again first. Drivers cannot find it until then.</p>
        @endif
        @include('partials.parking_form')

        @if ($images)
            <section class="section" style="margin-top: 3rem">
                <h2>Delete photos</h2>
                <form class="form" method="POST" action="{{ route('edit-parking.remove-images', $garage->garage_id) }}" data-confirm="Delete the selected photos?">
                    @csrf
                    <div class="photos" style="grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); margin: 0">
                        @foreach ($images as $image)
                            <label>
                                <img class="photo" src="{{ \App\Support\Photos::url($image) }}" alt="Garage photo {{ $loop->iteration }}" width="400" height="300" loading="lazy" decoding="async">
                                <span class="choice"><input type="checkbox" name="images[]" value="{{ $image }}"> Photo {{ $loop->iteration }}</span>
                            </label>
                        @endforeach
                    </div>
                    <button class="button is-danger">Delete selected photos</button>
                </form>
            </section>
        @endif

        <section class="section" style="margin-top: 3rem">
            <h2>Reviews</h2>
            @include('partials.review_list')
        </section>

        <section class="section" style="margin-top: 3rem">
            <h2>Delete this garage</h2>
            <p>This also deletes its past bookings. You cannot delete it while it has upcoming bookings, refunds or unpaid earnings.</p>
            <form method="POST" action="{{ route('edit-parking.destroy', $garage->garage_id) }}" data-confirm="Delete this garage and all its bookings? This cannot be undone.">
                @csrf
                <button class="button is-danger">Delete garage</button>
            </form>
        </section>
    </div>
@endsection

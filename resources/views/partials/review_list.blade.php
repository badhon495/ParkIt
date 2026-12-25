{{-- Needs $reviews. Admins can delete one. --}}
@forelse ($reviews as $review)
    <article class="review">
        <p><strong>{{ str_repeat('★', $review->rating) }}<span class="sr-only">{{ $review->rating }} of 5</span></strong> {{ $review->driver_name }}, {{ \Illuminate\Support\Carbon::parse($review->created_at)->format('j M Y') }}</p>
        @if ($review->comment)<p>{{ $review->comment }}</p>@endif
        @if (session('user_type') === 'admin')
            <form method="POST" action="{{ route('admin.reviews.delete', $review->id) }}" data-confirm="Delete this review?">
                @csrf
                <button class="button is-danger">Delete review</button>
            </form>
        @endif
    </article>
@empty
    <p class="muted">No reviews yet. Drivers can write one after they have parked here.</p>
@endforelse

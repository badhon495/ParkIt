{{-- "★ 4.5 (3)". Shows nothing for a garage nobody has rated. --}}
@props(['rating'])
@if ($rating)
    <span class="rating"><span aria-hidden="true">★ {{ number_format($rating->average, 1) }} ({{ $rating->reviews }})</span><span class="sr-only">Rated {{ number_format($rating->average, 1) }} of 5 by {{ $rating->reviews }} {{ Str::plural('driver', $rating->reviews) }}</span></span>
@endif

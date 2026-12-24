@props(['images'])
@php $first = json_decode($images ?? '[]', true)[0] ?? null; @endphp
@if ($first)
    <img class="photo" src="{{ \App\Support\Photos::url($first) }}" alt="" width="400" height="300" loading="lazy" decoding="async">
@else
    <div class="photo no-photo">No photo yet</div>
@endif

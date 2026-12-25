{{-- A map with the garage's pin. With pick, a tap moves the pin and fills in the form around it. --}}
@props(['garage' => null, 'pick' => false])
<div class="map" data-map="{{ json_encode(['lat' => old('latitude', $garage?->latitude), 'lng' => old('longitude', $garage?->longitude), 'pick' => $pick]) }}" role="region" aria-label="Map"></div>

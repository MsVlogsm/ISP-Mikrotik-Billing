@php
    $officeLng = $officeCoordinates[0];
    $officeLat = $officeCoordinates[1];
@endphp
<x-app-layout>
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
            <h2 class="mb-1">Saghata FTTH GIS</h2>
            <p class="text-muted mb-0">Historical LGED reference overlay and X-Link office reference point. No cable route or field location is inferred.</p>
        </div>
        <a href="{{ route('ipilot.gis.outside-plant') }}" class="btn btn-outline-secondary">Outside Plant Inventory</a>
    </div>

    @if (empty($mapboxToken))
        <div class="alert alert-warning">Mapbox public token is not configured for this environment. Set MAPBOX_PUBLIC_TOKEN in the staging environment to enable the map.</div>
    @endif
    @if (!$overlayAvailable)
        <div class="alert alert-info">Historical map raster is not installed in this staging release yet. The georeferenced overlay layer will appear after the approved image asset is added.</div>
    @endif

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <strong>Saghata Upazila</strong>
                <div class="small text-muted">X-Link Office: {{ number_format($officeLat, 7) }}, {{ number_format($officeLng, 7) }}</div>
            </div>
            @if ($overlayAvailable)
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <label class="small mb-0"><input id="saghata-overlay-toggle" type="checkbox" checked> Historical overlay</label>
                    <label class="small mb-0" for="saghata-overlay-opacity">Opacity <input id="saghata-overlay-opacity" type="range" min="0" max="1" step="0.05" value="0.72"></label>
                </div>
            @endif
        </div>
        <div id="saghata-gis-map" style="height: min(72vh, 760px); min-height: 420px; width: 100%;"></div>
        <div class="card-footer small text-muted">
            Historical source: LGED Saghata Upazila map. Approximate grid-based georeferencing only; not authoritative for construction or cable placement. Actual backbone routes require field GPS survey.
        </div>
    </div>
</div>
</x-app-layout>

@if (!empty($mapboxToken))
    @push('styles')
        <link href="https://api.mapbox.com/mapbox-gl-js/v3.35.0/mapbox-gl.css" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="https://api.mapbox.com/mapbox-gl-js/v3.35.0/mapbox-gl.js"></script>
        <script>
            (() => {
                if (!window.mapboxgl || document.getElementById('saghata-gis-map')?.dataset.mapInitialized) return;

                mapboxgl.accessToken = @json($mapboxToken);
                const map = new mapboxgl.Map({
                    container: 'saghata-gis-map',
                    style: 'mapbox://styles/mapbox/standard',
                    center: @json($officeCoordinates),
                    zoom: 11
                });

                document.getElementById('saghata-gis-map').dataset.mapInitialized = '1';
                map.addControl(new mapboxgl.NavigationControl(), 'top-right');
                map.addControl(new mapboxgl.ScaleControl({ unit: 'metric' }), 'bottom-left');

                new mapboxgl.Marker({ color: '#dc2626' })
                    .setLngLat(@json($officeCoordinates))
                    .setPopup(new mapboxgl.Popup({ offset: 24 }).setText('X-Link Office — Saghata'))
                    .addTo(map);

                @if ($overlayAvailable)
                    map.on('load', () => {
                        map.addSource('saghata-historic-map', {
                            type: 'image',
                            url: @json($overlayUrl),
                            coordinates: @json($overlayCoordinates)
                        });
                        map.addLayer({
                            id: 'saghata-historic-map-layer',
                            type: 'raster',
                            source: 'saghata-historic-map',
                            paint: { 'raster-opacity': 0.72, 'raster-fade-duration': 0 }
                        });

                        document.getElementById('saghata-overlay-toggle')?.addEventListener('change', (event) => {
                            map.setLayoutProperty('saghata-historic-map-layer', 'visibility', event.target.checked ? 'visible' : 'none');
                        });
                        document.getElementById('saghata-overlay-opacity')?.addEventListener('input', (event) => {
                            map.setPaintProperty('saghata-historic-map-layer', 'raster-opacity', Number(event.target.value));
                        });
                    });
                @endif
            })();
        </script>
    @endpush
@endif

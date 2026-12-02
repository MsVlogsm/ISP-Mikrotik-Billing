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
            Basemap: OpenFreeMap via MapLibre GL JS. Historical source: LGED Saghata Upazila map. Approximate grid-based georeferencing only; not authoritative for construction or cable placement. Actual backbone routes require field GPS survey.
        </div>
    </div>
</div>
</x-app-layout>

@push('styles')
    <link href="https://unpkg.com/maplibre-gl@5.6.2/dist/maplibre-gl.css" rel="stylesheet">
@endpush
@push('scripts')
    <script src="https://unpkg.com/maplibre-gl@5.6.2/dist/maplibre-gl.js"></script>
    <script>
        (() => {
            const container = document.getElementById('saghata-gis-map');
            if (!window.maplibregl || !container || container.dataset.mapInitialized) return;

            const map = new maplibregl.Map({
                container: container,
                style: 'https://tiles.openfreemap.org/styles/liberty',
                center: @json($officeCoordinates),
                zoom: 11
            });

            container.dataset.mapInitialized = '1';
            map.addControl(new maplibregl.NavigationControl(), 'top-right');
            map.addControl(new maplibregl.ScaleControl({ unit: 'metric' }), 'bottom-left');

            new maplibregl.Marker({ color: '#dc2626' })
                .setLngLat(@json($officeCoordinates))
                .setPopup(new maplibregl.Popup({ offset: 24 }).setText('X-Link Office — Saghata'))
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

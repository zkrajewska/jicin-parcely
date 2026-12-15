// Parcels are drawn only from this zoom level up.
// Below it there would be too many of them, so we show only cadastral area outlines.
const MIN_PARCEL_ZOOM = 16; 

const EMPTY = { type: 'FeatureCollection', features: [] };

const map = new maplibregl.Map({
    container: 'map',
    center: [15.351, 50.437], // Jičín [longitude, latitude]
    zoom: 13,
    style: {
        version: 8,
        sources: {
            osm: {
                type: 'raster',
                tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
                tileSize: 256,
                maxzoom: 19,
                attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> | Data: © ČÚZK', 
            },
        },
        layers: [{ id: 'osm', type: 'raster', source: 'osm'}],
    },
});

// Zoom buttons in the bottom right corner, so they don't overlap the parcel panel.
map.addControl(new maplibregl.NavigationControl(), 'bottom-right');

map.on('load', () => {
    // Cadastral area outlines: loaded once, they are only 5 shapes.
    map.addSource('areas', { type: 'geojson', data: '/api/areas' });
    map.addLayer({
        id: 'areas-line',
        type: 'line',
        source: 'areas',
        paint: { 'line-color': '#d9480f', 'line-width': 2 },
    });

    // Parcels: start empty, filled by loadVisibleParcels() for the visible part of the map.
    map.addSource('parcels', { type: 'geojson', data: EMPTY });
    map.addLayer({
        id: 'parcels-fill',
        type: 'fill',
        source: 'parcels',
        paint: { 'fill-color': '#1c7ed6', 'fill-opacity': 0.15 },
    });
    map.addLayer({
        id: 'parcels-line',
        type: 'line',
        source: 'parcels',
        paint: { 'line-color': '#1c7ed6', 'line-width': 1 },
    });

    // The selected parcel, drawn on top in a stronger colour.
    map.addSource('selected', { type: 'geojson', data: EMPTY });
    map.addLayer({
        id: 'selected-fill',
        type: 'fill',
        source: 'selected',
        paint: { 'fill-color': '#f59f00', 'fill-opacity': 0.5 },
    });

    loadVisibleParcels();
});

// After every pan or zoom, load the parcels for the new view.
map.on('moveend', loadVisibleParcels);

// The previous request, so we can cancel it when the user moves the map again.
let currentRequest = null;

/**
 * Asks the API for parcels in the visible rectangle and draws them.
 */
async function loadVisibleParcels() {
    const tooFar = map.getZoom() < MIN_PARCEL_ZOOM;
    document.getElementById('hint').hidden = !tooFar;

    if (currentRequest) {
        currentRequest.abort(); // the old answer is no longer needed
    }

    if (tooFar) {
        map.getSource('parcels').setData(EMPTY);
        return;
    }

    const b = map.getBounds();
    const bbox = [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()].join(',');

    currentRequest = new AbortController();
    try {
        const response = await fetch(`/api/parcels?bbox=${bbox}`, { signal: currentRequest.signal });
        map.getSource('parcels').setData(await response.json());
    } catch (error) {
        if (error.name !== 'AbortError') {
            console.error('Loading parcels failed', error);
        }
    }
}

// Click on a parcel: load its details and show them in the panel.
map.on('click', 'parcels-fill', async (event) => {
    const id = event.features[0].id;
    const response = await fetch(`/api/parcels/${id}`);
    if (!response.ok) {
        return;
    }
    showParcel(await response.json());
});

// Pointer cursor over parcels, so it is clear they can be clicked.
map.on('mouseenter', 'parcels-fill', () => (map.getCanvas().style.cursor = 'pointer'));
map.on('mouseleave', 'parcels-fill', () => (map.getCanvas().style.cursor = ''));

/**
 * Fills the side panel with the parcel data and highlights the parcel on the map.
 * textContent (not innerHTML) is used, so the data can never be run as HTML.
 */
function showParcel(parcel) {
    document.getElementById('parcel-label').textContent = parcel.label;
    document.getElementById('parcel-area').textContent = `${parcel.area_name} (${parcel.area_code})`;
    document.getElementById('parcel-size').textContent = `${parcel.area_m2.toLocaleString('cs-CZ')} m²`;
    document.getElementById('parcel-id').textContent = parcel.id;
    document.getElementById('parcel-link').href = parcel.cuzk_url;
    document.getElementById('panel').hidden = false;

    map.getSource('selected').setData({ type: 'Feature', geometry: parcel.geometry, properties: {} });
}

document.getElementById('panel-close').addEventListener('click', () => {
    document.getElementById('panel').hidden = true;
    map.getSource('selected').setData(EMPTY);
});
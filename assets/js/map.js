// The public point is rounded by up to 740 metres, so an 800 metre circle always covers the real place.
const MAP_AREA_METRES = 800;

function streetTiles() {
    return L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        className: 'street-tiles',
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
    });
}

// Every map on the site starts here. Leaflet loads first and gives us L.
// The location picker passes its own tiles and options. The other maps use the street map.
function createMap(element, center, zoom, tiles = streetTiles(), options = {}) {
    const map = L.map(element, { zoomControl: false, scrollWheelZoom: false, ...options }).setView(center, zoom);
    // Hide the Leaflet name and flag. The credits of the map images must stay because of their licenses.
    map.attributionControl.setPrefix(false);
    L.control.zoom({ zoomInTitle: element.dataset.zoomIn, zoomOutTitle: element.dataset.zoomOut }).addTo(map);
    tiles.addTo(map);
    return map;
}

function drawPlace(element) {
    const point = [Number(element.dataset.latitude), Number(element.dataset.longitude)];
    if (element.dataset.map === 'area') {
        L.circle(point, { radius: MAP_AREA_METRES, color: '#c23428' }).addTo(createMap(element, point, 13));
    } else {
        L.marker(point, { alt: element.getAttribute('aria-label') }).addTo(createMap(element, point, 15));
    }
}

document.querySelectorAll('[data-map="area"], [data-map="pin"]').forEach(drawPlace);

// Close enough to see the building on the satellite images. The street map shows more at a wider view.
const PLACE_ZOOM = 18;
const STREET_ZOOM = 15;

function streetTiles() {
    return L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        className: 'street-tiles',
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
    });
}

// Satellite images. blankTile=false makes Esri send an error, not a grey picture, where it has no image.
// With a key, Esri uses other addresses: https://developers.arcgis.com/rest/basemap-styles/service-data/
function satelliteTiles(key) {
    const address = key ? 'https://ibasemaps-api.arcgis.com/arcgis/rest/services/' : 'https://services.arcgisonline.com/ArcGIS/rest/services/';
    const images = L.tileLayer(address + 'World_Imagery/MapServer/tile/{z}/{y}/{x}?blankTile=false' + (key && '&token=' + key), {
        maxZoom: 19,
        maxNativeZoom: 19,
        attribution: 'Powered by <a href="https://www.esri.com">Esri</a>. Images: Esri, Vantor, Earthstar Geographics, and the GIS User Community',
    });
    // No image at this zoom: enlarge the images from one zoom level out. Stop at 15, because then Esri itself is down.
    images.on('tileerror', (event) => {
        if (event.coords.z > 15) {
            images.options.maxNativeZoom = event.coords.z - 1;
            images.redraw();
        }
    });
    return images;
}

// The names of towns and roads, placed over the satellite images.
function nameTiles(key) {
    if (key) {
        // Each picture is 512 pixels, twice the usual size, so Leaflet asks for one zoom level less.
        return L.tileLayer('https://static-map-tiles-api.arcgis.com/arcgis/rest/services/static-basemap-tiles-service/v1/arcgis/imagery/labels/static/tile/{z}/{y}/{x}?token=' + key, {
            tileSize: 512,
            zoomOffset: -1,
            minZoom: 1,
            maxZoom: 19,
            attribution: 'Names: Esri, TomTom, Garmin, FAO, NOAA, USGS, &copy; OpenStreetMap contributors, and the GIS User Community',
        });
    }
    // Without a key the names stop at zoom 16. Closer than 17 they would only be large blurred letters, so they disappear.
    return L.tileLayer('https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 17,
        maxNativeZoom: 16,
        attribution: 'Names: Esri, HERE, Garmin, &copy; OpenStreetMap contributors, and the GIS user community',
    });
}

// The page leaves the two buttons out when it has no satellite map.
function viewButtons(element) {
    return element.parentElement.querySelectorAll('[data-map-view]');
}

// Every map on the site starts here. Leaflet loads first and gives us L.
// Returns the map and its satellite images. The location picker needs both.
function createMap(element, center, zoom, options = {}) {
    const buttons = viewButtons(element);
    const key = encodeURIComponent(element.dataset.esriKey);
    const images = satelliteTiles(key);
    const views = { satellite: L.layerGroup([images, nameTiles(key)]), streets: streetTiles() };
    const map = L.map(element, { zoomControl: false, scrollWheelZoom: false, ...options }).setView(center, zoom);
    // Hide the Leaflet name and flag. The credits of the map images must stay because of their licenses.
    map.attributionControl.setPrefix(false);
    L.control.zoom({ zoomInTitle: element.dataset.zoomIn, zoomOutTitle: element.dataset.zoomOut }).addTo(map);

    function showView(name) {
        for (const button of buttons) {
            const tiles = views[button.dataset.mapView];
            const chosen = button.dataset.mapView === name;
            button.setAttribute('aria-pressed', String(chosen));
            if (chosen) {
                tiles.addTo(map);
            } else {
                tiles.remove();
            }
        }
    }

    for (const button of buttons) {
        button.addEventListener('click', () => showView(button.dataset.mapView));
    }
    (buttons.length > 0 ? views.satellite : views.streets).addTo(map);
    return { map, images };
}

function drawPlace(element) {
    const point = [Number(element.dataset.latitude), Number(element.dataset.longitude)];
    const zoom = viewButtons(element).length > 0 ? PLACE_ZOOM : STREET_ZOOM;
    const { map } = createMap(element, point, zoom);
    L.marker(point, { alt: element.getAttribute('aria-label') }).addTo(map);
}

document.querySelectorAll('[data-map="pin"]').forEach(drawPlace);

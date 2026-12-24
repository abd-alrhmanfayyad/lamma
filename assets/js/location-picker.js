const locationPicker = document.querySelector('.location-picker');

if (locationPicker) {
    const texts = locationPicker.dataset;
    const jordan = JSON.parse(texts.jordan);
    const searchBox = locationPicker.querySelector('.location-search');
    const search = locationPicker.querySelector('[role="combobox"]');
    const results = locationPicker.querySelector('[role="listbox"]');
    const message = locationPicker.querySelector('[role="status"]');
    const pinError = locationPicker.querySelector('.location-error');
    const latitude = locationPicker.querySelector('[name="latitude"]');
    const longitude = locationPicker.querySelector('[name="longitude"]');
    const cityList = locationPicker.querySelector('[name="city"]');
    const cityByHand = locationPicker.querySelector('[name="city_by_hand"]');
    const nearestNote = locationPicker.querySelector('.location-nearest');
    const clearButton = locationPicker.querySelector('[data-location-clear]');
    const viewButtons = locationPicker.querySelectorAll('[data-map-view]');
    const fingerHint = locationPicker.querySelector('.finger-hint');
    const mapBox = locationPicker.querySelector('[data-map="picker"]');
    const touchScreen = matchMedia('(pointer: coarse)').matches;
    const PLACE_ZOOM = 18;
    const CITY_ZOOM = 13;
    const OPENING_ZOOM = 10;

    // Satellite images. blankTile=false makes Esri send an error, not a grey picture, where it has no image.
    // With a key, Esri uses other addresses: https://developers.arcgis.com/rest/basemap-styles/service-data/
    const key = encodeURIComponent(texts.esriKey);
    const imageAddress = key ? 'https://ibasemaps-api.arcgis.com/arcgis/rest/services/' : 'https://services.arcgisonline.com/ArcGIS/rest/services/';
    const images = L.tileLayer(imageAddress + 'World_Imagery/MapServer/tile/{z}/{y}/{x}?blankTile=false' + (key && '&token=' + key), {
        maxZoom: 19,
        maxNativeZoom: 19,
        attribution: 'Powered by <a href="https://www.esri.com">Esri</a>. Images: Esri, Vantor, Earthstar Geographics, and the GIS User Community',
    });
    // Without a key the names stop at zoom 16. Closer than 17 they would only be large blurred letters, so they disappear.
    const openNames = L.tileLayer('https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 17,
        maxNativeZoom: 16,
        attribution: 'Names: Esri, HERE, Garmin, &copy; OpenStreetMap contributors, and the GIS user community',
    });
    // With a key each picture is 512 pixels, twice the usual size, so Leaflet asks for one zoom level less.
    const keyNames = L.tileLayer('https://static-map-tiles-api.arcgis.com/arcgis/rest/services/static-basemap-tiles-service/v1/arcgis/imagery/labels/static/tile/{z}/{y}/{x}?token=' + key, {
        tileSize: 512,
        zoomOffset: -1,
        minZoom: 1,
        maxZoom: 19,
        attribution: 'Names: Esri, TomTom, Garmin, FAO, NOAA, USGS, &copy; OpenStreetMap contributors, and the GIS User Community',
    });
    const views = { satellite: L.layerGroup([images, key ? keyNames : openNames]), streets: streetTiles() };
    // The page leaves the two buttons out when it has no satellite map.
    const openingView = viewButtons.length > 0 ? views.satellite : views.streets;

    // On a phone one finger scrolls the page and two fingers move the map, so scrolling never gets stuck.
    const map = createMap(mapBox, cityCentre('Amman'), OPENING_ZOOM, openingView, { dragging: !touchScreen });
    const pin = L.marker([0, 0], {
        draggable: true,
        alt: texts.pin,
        icon: L.icon({ iconUrl: texts.pinImage, iconSize: [48, 60], iconAnchor: [24, 58] }),
    });
    let timer;
    let hintTimer;
    let request;
    let places = [];
    let active = -1;
    let started = false;

    function say(text) {
        message.textContent = text;
    }

    function insideJordan(lat, lng) {
        return lat >= jordan.south && lat <= jordan.north && lng >= jordan.west && lng <= jordan.east;
    }

    function showView(name) {
        for (const button of viewButtons) {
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

    // No image at this zoom: enlarge the images from one zoom level out. Stop at 15, because then Esri itself is down.
    function useWiderImages(event) {
        if (event.coords.z > 15) {
            images.options.maxNativeZoom = event.coords.z - 1;
            images.redraw();
        }
    }

    function showArea(lat, lng, zoom) {
        // The new area may have closer images than the last one.
        images.options.maxNativeZoom = 19;
        map.setView([lat, lng], zoom);
    }

    // The two hidden fields hold the location. After a refused drag the pin goes back to them.
    function drawPin() {
        clearButton.hidden = latitude.value === '';
        if (latitude.value === '') {
            pin.remove();
        } else {
            pin.setLatLng([Number(latitude.value), Number(longitude.value)]).addTo(map);
        }
    }

    // Clicks, drags, search results and typed numbers all come through here, so all get the same check.
    function setLocation(lat, lng) {
        const allowed = insideJordan(lat, lng);
        if (allowed) {
            latitude.value = lat.toFixed(6);
            longitude.value = lng.toFixed(6);
            pinError.textContent = '';
            chooseNearestCity(lat, lng);
        }
        drawPin();
        say(allowed ? texts.set : texts.outside);
        return allowed;
    }

    function moveTo(lat, lng) {
        if (setLocation(lat, lng)) {
            showArea(lat, lng, PLACE_ZOOM);
            return true;
        }
        return false;
    }

    function nearestCity(lat, lng) {
        let nearest = null;
        let shortest = Infinity;
        for (const option of cityList.options) {
            if (!option.dataset.latitude) {
                continue;
            }
            const north = lat - Number(option.dataset.latitude);
            // One degree east is shorter than one degree north, and the cosine corrects that.
            const east = (lng - Number(option.dataset.longitude)) * Math.cos(lat * Math.PI / 180);
            const distance = north * north + east * east;
            if (distance < shortest) {
                shortest = distance;
                nearest = option;
            }
        }
        return nearest;
    }

    // An old city outside the list was typed by the host, so it counts as chosen by hand.
    function chosenByHand() {
        return cityByHand.value === '1' || (cityList.value !== '' && !cityList.selectedOptions[0].dataset.latitude);
    }

    function chooseNearestCity(lat, lng) {
        if (chosenByHand()) {
            return;
        }
        cityList.value = nearestCity(lat, lng).value;
        nearestNote.textContent = texts.nearest;
        // Updates the listing preview. Only the host causes a "change" event.
        cityList.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function pickCity() {
        cityByHand.value = cityList.value === '' ? '' : '1';
        nearestNote.textContent = '';
        showChosenCity();
    }

    // Null when the city is not in the list, or is an old one that has no centre.
    function cityCentre(name) {
        const city = [...cityList.options].find((option) => option.value === name)?.dataset;
        return city?.latitude ? [Number(city.latitude), Number(city.longitude)] : null;
    }

    // Before there is a pin, the map follows the chosen city.
    function showChosenCity() {
        const centre = cityCentre(cityList.value);
        if (latitude.value === '' && centre) {
            showArea(...centre, CITY_ZOOM);
        }
    }

    // A pin or a chosen city opens at its own place. Without them, start at the city of the host's newest listing,
    // then at the host's position, and otherwise stay around Amman, where the map was created.
    function openMap() {
        const lastCity = cityCentre(texts.lastCity);
        if (latitude.value !== '') {
            showArea(Number(latitude.value), Number(longitude.value), PLACE_ZOOM);
        } else if (cityCentre(cityList.value)) {
            showChosenCity();
        } else if (lastCity) {
            showArea(...lastCity, OPENING_ZOOM);
        } else {
            openNearHost();
        }
    }

    // Only moves the map. The permission is checked first, so the browser never shows its question here.
    async function openNearHost() {
        const permission = await navigator.permissions?.query({ name: 'geolocation' });
        if (permission?.state !== 'granted') {
            return;
        }
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            // The position can take a few seconds. Do not move the map if the host is already using it.
            if (!started && insideJordan(coords.latitude, coords.longitude)) {
                showArea(coords.latitude, coords.longitude, OPENING_ZOOM);
            }
        }, null, { maximumAge: 600000, timeout: 5000 });
    }

    function pinIsMissing() {
        const missing = texts.pinRequired === '1' && latitude.value === '';
        pinError.textContent = missing ? texts.pinMissing : '';
        return missing;
    }

    function showFingerHint(event) {
        if (event.touches.length > 1 || event.target.closest('.leaflet-marker-icon')) {
            return;
        }
        fingerHint.hidden = false;
        clearTimeout(hintTimer);
        hintTimer = setTimeout(() => { fingerHint.hidden = true; }, 1200);
    }

    function clearLocation() {
        latitude.value = '';
        longitude.value = '';
        drawPin();
        say(texts.cleared);
    }

    function useCurrentLocation() {
        navigator.geolocation.getCurrentPosition(
            (position) => moveTo(position.coords.latitude, position.coords.longitude),
            () => say(texts.denied)
        );
    }

    // Reads two numbers like "32.3326, 35.7517". Copied text can also contain invisible direction marks.
    function readCoordinates(text) {
        const numbers = text.replace(/[\u200e\u200f]/g, '')
            .match(/^\s*(-?\d{1,3}(?:\.\d+)?)\s*[,،\s]\s*(-?\d{1,3}(?:\.\d+)?)\s*$/);
        return numbers ? [Number(numbers[1]), Number(numbers[2])] : null;
    }

    function searchNow() {
        const text = search.value.trim();
        const point = readCoordinates(text);
        if (point) {
            moveTo(...point);
        } else if (text.length >= 3) {
            findPlaces(text);
        }
    }

    async function findPlaces(text) {
        request?.abort();
        request = new AbortController();
        // Photon has no Arabic option. "default" returns the local names, which are Arabic in Jordan.
        const language = document.documentElement.lang === 'ar' ? 'default' : 'en';
        const query = new URLSearchParams({ q: text, limit: 5, countrycode: 'JO', lang: language });
        try {
            const response = await fetch('https://photon.komoot.io/api/?' + query, { signal: request.signal });
            if (!response.ok) {
                throw new Error('Photon returned ' + response.status);
            }
            showResults((await response.json()).features);
        } catch (error) {
            // An aborted request is not a failure: the host typed something newer.
            if (error.name !== 'AbortError') {
                say(texts.failed);
            }
        }
    }

    function placeName(place) {
        const parts = [place.name, place.street, place.city, place.state];
        return [...new Set(parts.filter(Boolean))].join(' · ');
    }

    function resultItem(feature, index) {
        const item = document.createElement('li');
        item.id = 'location-result-' + index;
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', 'false');
        // textContent escapes the name, so text from Photon can never run as HTML.
        item.textContent = placeName(feature.properties);
        item.addEventListener('click', () => choosePlace(feature));
        return item;
    }

    function showResults(features) {
        closeResults();
        places = features;
        results.replaceChildren(...features.map(resultItem));
        results.hidden = features.length === 0;
        search.setAttribute('aria-expanded', String(features.length > 0));
        say(features.length > 0 ? '' : texts.none);
    }

    function closeResults() {
        places = [];
        active = -1;
        results.hidden = true;
        search.setAttribute('aria-expanded', 'false');
        search.removeAttribute('aria-activedescendant');
    }

    function choosePlace(feature) {
        const [lng, lat] = feature.geometry.coordinates;
        search.value = placeName(feature.properties);
        closeResults();
        if (moveTo(lat, lng)) {
            say(texts.found);
        }
    }

    function highlight(index) {
        results.children[active]?.setAttribute('aria-selected', 'false');
        active = (index + places.length) % places.length;
        results.children[active].setAttribute('aria-selected', 'true');
        search.setAttribute('aria-activedescendant', results.children[active].id);
    }

    function pressEnter() {
        clearTimeout(timer);
        if (places.length > 0) {
            choosePlace(places[Math.max(active, 0)]);
        } else {
            searchNow();
        }
    }

    search.addEventListener('input', () => {
        clearTimeout(timer);
        request?.abort();
        closeResults();
        say('');
        timer = setTimeout(searchNow, 400);
    });
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            // Enter chooses a place. It must not submit the whole listing.
            event.preventDefault();
            pressEnter();
        } else if (event.key === 'ArrowDown' && places.length > 0) {
            event.preventDefault();
            highlight(active + 1);
        } else if (event.key === 'ArrowUp' && places.length > 0) {
            event.preventDefault();
            highlight(Math.max(active, 0) - 1);
        } else if (event.key === 'Escape' || event.key === 'Tab') {
            closeResults();
        }
    });
    document.addEventListener('click', (event) => {
        if (!searchBox.contains(event.target)) {
            closeResults();
        }
    });
    map.on('click', (event) => setLocation(event.latlng.lat, event.latlng.lng));
    pin.on('dragend', () => setLocation(pin.getLatLng().lat, pin.getLatLng().lng));
    locationPicker.querySelector('[data-location-current]').addEventListener('click', useCurrentLocation);
    clearButton.addEventListener('click', clearLocation);
    images.on('tileerror', useWiderImages);
    for (const button of viewButtons) {
        button.addEventListener('click', () => showView(button.dataset.mapView));
    }
    if (touchScreen) {
        mapBox.addEventListener('touchmove', showFingerHint, { passive: true });
    }
    cityList.addEventListener('change', pickCity);
    // The browser checks the required fields first. Show both messages when the city and the pin are missing.
    cityList.addEventListener('invalid', pinIsMissing);
    cityList.form.addEventListener('submit', (event) => {
        if (pinIsMissing()) {
            event.preventDefault();
            pinError.focus();
        }
    });

    // "true" listens before Leaflet does, because Leaflet can stop these events on its zoom buttons.
    for (const type of ['pointerdown', 'keydown', 'input']) {
        locationPicker.addEventListener(type, () => { started = true; }, true);
    }

    drawPin();
    openMap();
}

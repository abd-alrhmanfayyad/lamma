const locationPicker = document.querySelector('.location-picker');

if (locationPicker) {
    const texts = locationPicker.dataset;
    const jordan = JSON.parse(texts.jordan);
    const searchBox = locationPicker.querySelector('.location-search');
    const search = locationPicker.querySelector('[role="combobox"]');
    const results = locationPicker.querySelector('[role="listbox"]');
    const message = locationPicker.querySelector('[role="status"]');
    const latitude = locationPicker.querySelector('[name="latitude"]');
    const longitude = locationPicker.querySelector('[name="longitude"]');
    const map = createMap(locationPicker.querySelector('[data-map="picker"]'), [31.3, 36.4], 7);
    const pin = L.marker([0, 0], { draggable: true, alt: texts.pin });
    let timer;
    let request;
    let places = [];
    let active = -1;

    function say(text) {
        message.textContent = text;
    }

    function insideJordan(lat, lng) {
        return lat >= jordan.south && lat <= jordan.north && lng >= jordan.west && lng <= jordan.east;
    }

    // The two hidden fields hold the location. After a refused drag the pin goes back to them.
    function drawPin() {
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
        }
        drawPin();
        say(allowed ? texts.set : texts.outside);
        return allowed;
    }

    function moveTo(lat, lng) {
        if (setLocation(lat, lng)) {
            map.setView([lat, lng], 16);
        }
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
        moveTo(lat, lng);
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
    locationPicker.querySelector('[data-location-clear]').addEventListener('click', clearLocation);

    drawPin();
    if (latitude.value !== '') {
        map.setView(pin.getLatLng(), 15);
    }
}

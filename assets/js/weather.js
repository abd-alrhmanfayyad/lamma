const placeMap = document.querySelector('[data-map="pin"]');
const weather = document.querySelector('.stay-weather');
const checkIn = document.querySelector('[data-native-date] input');

if (placeMap && weather && checkIn) {
    const forecastDays = 16;
    const dateFormat = new Intl.DateTimeFormat(document.documentElement.dataset.dateLocale, {
        dateStyle: 'long', timeZone: 'UTC',
    });

    // Group Open-Meteo's weather codes by the icon we show.
    function weatherIcon(code) {
        if (code <= 1) return 'sun';
        if (code <= 3) return 'cloud';
        if (code === 45 || code === 48) return 'fog';
        if (code >= 95) return 'storm';
        if ([71, 73, 75, 77, 85, 86].includes(code)) return 'snow';
        return 'rain';
    }

    function showDay(daily, index) {
        const code = daily.weather_code?.[index];
        const high = daily.temperature_2m_max?.[index];
        const low = daily.temperature_2m_min?.[index];
        const chance = daily.precipitation_probability_max?.[index];
        if (![code, high, low, chance].every(Number.isFinite)) {
            weather.hidden = true;
            return;
        }

        const icon = weatherIcon(code);
        weather.querySelectorAll('[data-weather-icon]').forEach(item => {
            item.hidden = item.dataset.weatherIcon !== icon;
        });
        weather.querySelector('[data-weather-high]').textContent = Math.round(high) + '°C';
        weather.querySelector('[data-weather-low]').textContent = Math.round(low) + '°C';
        weather.querySelector('[data-weather-chance]').textContent = chance + '%';
    }

    function updateWeather(daily, date) {
        const later = date > daily.time[forecastDays - 1];
        weather.hidden = false;
        weather.querySelector('[data-weather-date]').textContent = dateFormat.format(new Date(date));
        weather.querySelector('[data-weather-later]').hidden = !later;
        weather.querySelector('[data-weather-forecast]').hidden = later;
        if (!later) {
            showDay(daily, daily.time.indexOf(date));
        }
    }

    function watchDate(daily) {
        let displayedDate;
        function refresh() {
            const date = checkIn.value || daily.time[0];
            if (date === displayedDate) return;
            displayedDate = date;
            updateWeather(daily, date);
        }

        refresh();
        checkIn.addEventListener('change', refresh);
        // The custom calendar sets the input silently when it selects or clears a date.
        const calendar = document.querySelector('.stay-calendar');
        if (calendar) {
            new MutationObserver(refresh).observe(calendar, { childList: true, subtree: true });
        }
    }

    async function loadWeather() {
        const { latitude, longitude } = placeMap.dataset;
        if (!latitude || !longitude) return;

        const query = new URLSearchParams({
            latitude, longitude, timezone: 'Asia/Amman', forecast_days: forecastDays,
            daily: 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max',
        });
        const response = await fetch('https://api.open-meteo.com/v1/forecast?' + query, { referrerPolicy: 'no-referrer' });
        if (!response.ok) return;
        const { daily } = await response.json();
        if (daily?.time?.length === forecastDays) {
            watchDate(daily);
        }
    }

    loadWeather().catch(() => { weather.hidden = true; });
}

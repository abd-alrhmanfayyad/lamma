const form = document.querySelector('.listing');
const locale = document.documentElement.lang;

// Show only the fields for the selected booking options.
for (const rate of document.querySelectorAll('.rate')) {
    const checkbox = rate.querySelector('input[type="checkbox"]');
    const fields = rate.querySelector('.rate-inputs');

    function toggleRate() {
        fields.hidden = !checkbox.checked;
        for (const input of fields.querySelectorAll('input')) {
            input.disabled = !checkbox.checked;
            input.required = checkbox.checked;
        }
    }

    checkbox.onchange = toggleRate;
    toggleRate();
}

// A list sends the city key, so the preview shows the text of the chosen option instead.
function fieldText(input) {
    if (input.tagName === 'SELECT') {
        return input.value === '' ? '' : input.selectedOptions[0].text;
    }
    return input.value.trim();
}

// Show the preview in the current language.
function previewField(field, id) {
    const input = form.elements[field];
    const output = document.getElementById(id);
    const placeholder = output.dataset.placeholder ?? output.textContent;
    function update() {
        output.textContent = fieldText(input) || placeholder;
    }
    input.oninput = update;
    update();
}

previewField('name_' + locale, 'preview-name');
previewField('city', 'preview-city');
previewField('capacity', 'preview-capacity');

if (document.getElementById('photos')) {
    setupListingPhotos();
}

function setupListingPhotos() {
    const photos = document.getElementById('photos');
    const cover = document.getElementById('cover');
    const sample = document.getElementById('sample');
    const thumbnails = document.getElementById('thumbnails');
    const existingPhotos = Array.from(document.querySelectorAll('.saved-photos label'));

    function updatePhotos() {
        const kept = existingPhotos.filter(photo => !photo.querySelector('input').checked);
        const files = Array.from(photos.files);
        // Allow older listings to keep extra photos without increasing the total.
        const tooMany = kept.length + files.length > Math.max(6, existingPhotos.length);
        let error = '';

        if (tooMany) {
            error = photos.dataset.limitError;
        } else if (files.length > 6 || files.some(file => file.size > 5 * 1024 * 1024)) {
            error = photos.dataset.error;
        }

        photos.setCustomValidity(error);
        const firstPhoto = kept[0]?.querySelector('img') || thumbnails.firstElementChild;
        cover.src = firstPhoto ? firstPhoto.src : cover.dataset.sample;
        sample.hidden = Boolean(firstPhoto);
    }

    photos.onchange = function () {
        // Release the previous preview URLs before creating new ones.
        for (const image of thumbnails.querySelectorAll('img')) {
            URL.revokeObjectURL(image.src);
        }
        thumbnails.replaceChildren();

        const files = Array.from(photos.files);
        if (files.length <= 6) {
            for (const file of files) {
                if (file.size > 5 * 1024 * 1024) continue;
                const image = new Image();
                image.alt = file.name;
                image.src = URL.createObjectURL(file);
                thumbnails.append(image);
            }
        }
        updatePhotos();
        photos.reportValidity();
    };

    for (const photo of existingPhotos) {
        photo.querySelector('input').onchange = updatePhotos;
    }
    updatePhotos();
}

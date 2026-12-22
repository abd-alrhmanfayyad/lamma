(() => {
    const picker = document.getElementById('edit-photos');
    const grid = document.getElementById('edit-photo-grid');
    const template = document.getElementById('edit-photo-template');
    const preview = document.getElementById('cover');
    const sample = document.getElementById('sample');
    const stageButton = picker.form.querySelector('.edit-stage-photos');
    const maxBytes = 5 * 1024 * 1024;
    const types = ['image/jpeg', 'image/png', 'image/webp'];

    function invalidFile(file) {
        return !file.size || file.size > maxBytes || (file.type && !types.includes(file.type));
    }

    function updatePhotos() {
        const kept = [];
        for (const card of grid.querySelectorAll('[data-edit-photo]')) {
            const removed = card.querySelector('input[type="checkbox"]').checked;
            const radio = card.querySelector('input[type="radio"]');
            radio.disabled = removed || card.hasAttribute('data-invalid-file');
            if (radio.disabled) radio.checked = false;
            if (!removed) kept.push(card);
        }
        const available = kept.filter(card => !card.hasAttribute('data-invalid-file'));
        // Pick the first valid photo if the previous cover was removed.
        const selected = available.find(card => card.querySelector('input[type="radio"]').checked) || available[0];
        if (selected) selected.querySelector('input[type="radio"]').checked = true;
        preview.src = selected ? selected.querySelector('img').src : preview.dataset.sample;
        sample.hidden = Boolean(selected);

        let message = '';
        if (kept.length > Number(picker.dataset.limit)) {
            message = picker.dataset.limitError;
        } else if (picker.files.length > 6 || kept.length !== available.length) {
            message = picker.dataset.fileError;
        }
        picker.setCustomValidity(message);
        stageButton.disabled = !picker.files.length;
    }

    picker.addEventListener('change', () => {
        // Replace only the new previews and leave existing photos in place.
        for (const card of grid.querySelectorAll('[data-new-photo]')) {
            const image = card.querySelector('img');
            if (image.hasAttribute('src')) URL.revokeObjectURL(image.src);
            card.remove();
        }
        for (const [index, file] of Array.from(picker.files).slice(0, 6).entries()) {
            const card = template.content.firstElementChild.cloneNode(true);
            const image = card.querySelector('img');
            image.alt = file.name;
            if (invalidFile(file)) card.setAttribute('data-invalid-file', '');
            else image.src = URL.createObjectURL(file);
            for (const control of card.querySelectorAll('input')) {
                // Use the file's position to match each new photo to its form controls.
                control.value = 'new:' + index;
            }
            grid.append(card);
        }
        updatePhotos();
        if (!picker.validity.valid) picker.reportValidity();
    });

    grid.addEventListener('change', updatePhotos);
    stageButton.addEventListener('click', event => {
        if (!picker.reportValidity()) event.preventDefault();
    });
    updatePhotos();
})();

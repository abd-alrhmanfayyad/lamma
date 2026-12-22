const viewer = document.getElementById('photo-viewer');
const photos = Array.from(document.querySelectorAll('#property-photos a'));
const fullPhoto = viewer.querySelector('.photo-full');
const photoCount = viewer.querySelector('.photo-count');
const isRtl = document.documentElement.dir === 'rtl';
let photoIndex = 0;

function showPhoto(index) {
    // Wrap in both directions so Previous also works on the first photo.
    photoIndex = (index + photos.length) % photos.length;
    const photo = photos[photoIndex];
    fullPhoto.src = photo.href;
    fullPhoto.alt = photo.querySelector('img').alt;
    photoCount.textContent = (photoIndex + 1) + ' / ' + photos.length;
}

function openPhoto(link, index) {
    link.addEventListener('click', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        showPhoto(index);
        viewer.showModal();
    });
}

photos.forEach(openPhoto);
const openGallery = document.querySelector('[data-open-photos]');
if (openGallery) openPhoto(openGallery, 0);

viewer.querySelector('.photo-previous').onclick = () => showPhoto(photoIndex - 1);
viewer.querySelector('.photo-next').onclick = () => showPhoto(photoIndex + 1);

viewer.addEventListener('keydown', function (event) {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;

    // Match the keyboard arrows to the visible arrows in both languages.
    event.preventDefault();
    const next = isRtl ? event.key === 'ArrowLeft' : event.key === 'ArrowRight';
    showPhoto(photoIndex + (next ? 1 : -1));
});

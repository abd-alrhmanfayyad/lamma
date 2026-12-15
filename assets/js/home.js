const slides = document.querySelectorAll('.slide');
let current = 0;

function showSlide(number) {
    slides[current].classList.remove('active');
    current = (number + slides.length) % slides.length;
    slides[current].classList.add('active');
}

document.getElementById('previous').onclick = () => showSlide(current - 1);
document.getElementById('next').onclick = () => showSlide(current + 1);

const dateInput = document.querySelector('.date-field input');
function displayDate() {
    dateInput.parentElement.classList.toggle('has-date', dateInput.value !== '');
}
displayDate();
dateInput.onchange = displayDate;

const stayType = document.querySelector('select[name="type"]');
function displayType() {
    const icon = stayType.parentElement.querySelector('use');
    const name = stayType.value === 'overnight' ? 'moon' : 'sun';
    icon.setAttribute('href', 'assets/images/icons.svg#' + name);
}
displayType();
stayType.onchange = displayType;

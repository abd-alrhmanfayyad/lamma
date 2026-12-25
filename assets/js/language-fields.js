// Shows the errors of classes/LanguageText.php before the form is sent, so a host does not lose the chosen photos.
// The server decides. Script_Extensions accepts everything the server accepts.
const languageLetters = {
    ar: /^\p{Script_Extensions=Arabic}+$/u,
    en: /^\p{Script_Extensions=Latin}+$/u,
};

for (const field of document.querySelectorAll('[data-language]')) {
    const oldTexts = JSON.parse(field.dataset.oldTexts ?? '[]').map((text) => text.trim());

    function checkLanguage() {
        const text = field.value.trim();
        // Only letters count. \u0640 is tatweel, which only stretches a word.
        const letters = text.replace(/[\P{L}\u0640]+/gu, '');
        const allowed = text === '' || oldTexts.includes(text) || languageLetters[field.dataset.language].test(letters);
        field.setCustomValidity(allowed ? '' : field.dataset.languageError);
    }

    field.addEventListener('input', checkLanguage);
    checkLanguage();
}

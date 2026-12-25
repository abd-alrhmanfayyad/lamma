const validationText = JSON.parse(document.currentScript.dataset.validation);
let errorSequence = 0;

function fieldErrorText(field) {
    const state = field.validity;
    if (state.customError) return field.validationMessage;
    if (state.patternMismatch && field.title) return field.title;
    if (state.valueMissing) {
        if (field.type === 'checkbox') return validationText.confirm;
        if (field.type === 'radio' || field.tagName === 'SELECT') return validationText.choice;
        return validationText.required;
    }
    if (state.typeMismatch && field.type === 'email') return validationText.email;
    if (state.rangeUnderflow) return validationText.min.replace('%s', field.dataset.validationMin ?? field.min);
    if (state.rangeOverflow) return validationText.max.replace('%s', field.max);
    if (state.tooShort) return validationText.short.replace('%s', field.minLength);
    return validationText.invalid;
}

function linkFieldError(field, message) {
    message.id ||= 'field-error-' + ++errorSequence;
    // Keep existing field descriptions when adding the error message.
    const descriptions = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
    field.setAttribute('aria-describedby', [...new Set([...descriptions, message.id])].join(' '));
    field.setAttribute('aria-invalid', 'true');
    field.dataset.fieldError = message.id;
}

function clearFieldError(field) {
    const id = field.dataset.fieldError;
    if (!id) return;
    document.getElementById(id)?.remove();
    const other = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(item => item && item !== id);
    if (other.length) field.setAttribute('aria-describedby', other.join(' '));
    else field.removeAttribute('aria-describedby');
    field.removeAttribute('aria-invalid');
    delete field.dataset.fieldError;
}

// Server-rendered pages and dialog fragments use the same field links and focus order.
function showFormError(root) {
    // The page already placed these messages beside their fields, so only go to the first one.
    const wrong = root.querySelector('[data-field-error]:not(:disabled)');
    if (wrong && wrong.getClientRects().length) {
        wrong.focus();
        return true;
    }
    const message = [...root.querySelectorAll('[role="alert"]')].find(node =>
        node.textContent.trim() && node.getClientRects().length && !node.closest('dialog:not([open])'));
    if (!message) return false;
    const name = message.dataset.errorField;
    const field = name ? root.querySelector('[name="' + CSS.escape(name) + '"]:not(:disabled):not([type="hidden"])')
        : message.closest('label')?.querySelector('[aria-invalid="true"]');
    if (field && field.getClientRects().length) {
        const label = field.closest('label');
        if (!message.contains(field) && !label?.contains(message)) {
            const anchor = label?.classList.contains('upload') ? label : field;
            anchor.after(message);
            message.classList.add('field-error');
        }
        linkFieldError(field, message);
        field.focus();
    } else {
        message.tabIndex = -1;
        message.focus();
    }
    return true;
}

document.addEventListener('DOMContentLoaded', () => showFormError(document));

// Show the first invalid control in each submission, including dynamically loaded forms.
let invalidBatch = false;
document.addEventListener('invalid', event => {
    const field = event.target;
    if (!field.form || !field.getClientRects().length) return;
    event.preventDefault();
    if (invalidBatch) return;
    invalidBatch = true;
    setTimeout(() => { invalidBatch = false; }, 0);
    clearFieldError(field);
    const message = document.createElement('span');
    message.className = 'field-error';
    message.setAttribute('role', 'alert');
    message.textContent = fieldErrorText(field);
    const anchor = field.closest('label') || field;
    anchor.after(message);
    linkFieldError(field, message);
    field.focus();
}, true);

for (const type of ['input', 'change']) {
    document.addEventListener(type, event => {
        const field = event.target;
        if (field.dataset.fieldError && !field.validity.customError) clearFieldError(field);
        if (type === 'change' && field.form) {
            field.form.querySelectorAll('[data-field-error]').forEach(control => {
                if (control.disabled || (!control.validity.customError && control.type === 'file')) clearFieldError(control);
            });
        }
    });
}

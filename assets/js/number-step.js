// Keep the original decimal precision for typing, but move by whole units with the arrows.
function initializeNumberSteps(root) {
    root.querySelectorAll('input[type="number"][step^="0."]').forEach(setWholeStep);
}

function setWholeStep(field) {
    const precision = Number(field.step);
    const minimum = field.min;
    field.dataset.validationMin = minimum;
    const scale = Math.round(1 / precision);

    function syncStep() {
        const value = field.valueAsNumber;
        const units = Math.round(value * scale);
        // The browser uses min as the starting point for each step.
        if (Number.isFinite(value) && units / scale !== value) {
            field.min = minimum;
            field.step = String(precision);
            return;
        }
        const fraction = value > 0 ? (units % scale) / scale : 0;
        field.min = String(fraction || 1);
        field.step = '1';
    }

    syncStep();
    field.addEventListener('input', syncStep);
    // Wait for the browser to restore the original value before recalculating the step.
    field.form?.addEventListener('reset', () => queueMicrotask(syncStep));
}

initializeNumberSteps(document);

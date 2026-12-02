/**
 * Quantity stepper of a fixed buy bar (storefront shell spec, section 2): − n + drives the
 * page's quantity control read by the cart script ([data-qty], a select or a number input).
 *   <div data-qty-stepper="#sf-qty"> <button data-step="-1"> <output data-qty-value> <button data-step="1"> </div>
 * The limit is the source's own (option count, or its max); the stepper follows the source
 * when something else changes it (variant change, reset after "added").
 */
function limitOf(source) {
    return source.options ? source.options.length : Number(source.max) || 10;
}

function paint(box, source) {
    const value = Math.max(1, Number(source.value) || 1);
    const output = box.querySelector('[data-qty-value]');

    if (output) {
        output.textContent = String(value);
    }

    box.querySelector('[data-step="-1"]').disabled = source.disabled || value <= 1;
    box.querySelector('[data-step="1"]').disabled = source.disabled || value >= limitOf(source);
}

export function initQtyStepper(root = document) {
    root.querySelectorAll('[data-qty-stepper]:not([data-ready])').forEach((box) => {
        const source = document.querySelector(box.dataset.qtyStepper);

        if (!source) {
            return;
        }

        box.dataset.ready = '';
        paint(box, source);
        source.addEventListener('change', () => paint(box, source));
        box.addEventListener('click', (event) => {
            const step = event.target.closest('[data-step]');

            if (!step || step.disabled) {
                return;
            }

            const next = Math.min(limitOf(source), Math.max(1, (Number(source.value) || 1) + Number(step.dataset.step)));
            source.value = String(next);
            source.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
}

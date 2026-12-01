/**
 * Logo builder (x-vendor::logo-builder): image / text logo switch and the live text-logo
 * preview. Used by Appearance › Logo and the setup checklist logo modal.
 *
 *   - [data-logo-type] radios show the matching [data-logo-panel]; the hidden panel's
 *     controls are disabled so they are not submitted / validated in the browser
 *   - text, fonts, colour, background (or transparent) and shape update the previews
 *     through custom properties (no inline style in the markup)
 *   - the logo fonts (resources/css/panels/logo-fonts.css) load on demand
 *   - [data-logo-current] (the saved text logo) is painted from its data-logo-style
 */
let fontsRequested = false;

function loadFonts() {
    if (!fontsRequested) {
        fontsRequested = true;
        import('../../../css/panels/logo-fonts.css');
    }
}

function optionFont(select) {
    const option = select?.selectedOptions?.[0];

    return { family: option?.dataset.fontFamily || '', weight: option?.dataset.fontWeight || '700' };
}

function paint(element, { font, weight, color, background, radius }) {
    if (font) {
        element.style.setProperty('--logo-font', font);
    }

    if (weight) {
        element.style.setProperty('--logo-weight', weight);
    }

    element.style.setProperty('--logo-color', color || '#111827');
    element.style.setProperty('--logo-bg', background && background !== 'transparent' ? background : 'transparent');
    element.style.setProperty('--logo-radius', radius || '8px');
    element.style.setProperty('--logo-pad', background && background !== 'transparent' ? '0.35em 0.85em' : '0');
}

function bindCurrent(scope) {
    scope.querySelectorAll('[data-logo-current]').forEach((element) => {
        loadFonts();

        try {
            const style = JSON.parse(element.dataset.logoStyle || '{}');

            // A mark fills a dark avatar: a transparent logo gets a white tile so its colour stays readable.
            if (element.classList.contains('ui-logo-mark') && (!style.background || style.background === 'transparent')) {
                style.background = '#ffffff';
            }

            paint(element, style);
        } catch {
            /* keep the default look */
        }
    });
}

function bind(root) {
    const radios = [...root.querySelectorAll('[data-logo-type]')];
    const panels = [...root.querySelectorAll('[data-logo-panel]')];
    const texts = [...root.querySelectorAll('[data-logo-text]')];
    const fonts = { rtl: root.querySelector('[data-logo-font="rtl"]'), ltr: root.querySelector('[data-logo-font="ltr"]') };
    const color = root.querySelector('[data-logo-color]');
    const colorHex = root.querySelector('[data-logo-color-hex]');
    const background = root.querySelector('[data-logo-background]');
    const backgroundHex = root.querySelector('[data-logo-background-hex]');
    const backgroundValue = root.querySelector('[data-logo-background-value]');
    const transparent = root.querySelector('[data-logo-transparent]');
    const previews = [...root.querySelectorAll('[data-logo-sample]')];
    const storeName = root.dataset.storeName || '';

    const showPanel = () => {
        const type = radios.find((radio) => radio.checked)?.value || 'image';

        panels.forEach((panel) => {
            const active = panel.dataset.logoPanel === type;
            panel.hidden = !active;
            panel.querySelectorAll('input, select, textarea').forEach((control) => {
                if (control.type !== 'file' && control.name !== 'logo_keep[]') {
                    control.disabled = !active || (control === background && transparent?.checked);
                }
            });
        });

        if (type === 'text') {
            loadFonts();
        }
    };

    const textFor = (dir) => {
        const filled = texts.filter((input) => input.value.trim() !== '');
        const sameDir = filled.find((input) => input.dataset.logoDir === dir);
        const english = filled.find((input) => input.dataset.logoText === 'en');

        return (sameDir || english || filled[0])?.value.trim() || storeName;
    };

    const render = () => {
        const transparentOn = Boolean(transparent?.checked);
        const bg = transparentOn ? 'transparent' : background?.value || '#ffffff';
        const radius = root.querySelector('input[name="logo_shape"]:checked')?.value === 'rounded' ? '999px' : '8px';

        if (backgroundValue) {
            backgroundValue.value = bg;
        }

        if (background) {
            background.disabled = transparentOn || root.querySelector('[data-logo-panel="text"]')?.hidden === true;
        }

        if (backgroundHex) {
            backgroundHex.textContent = transparentOn ? '' : bg;
        }

        if (colorHex && color) {
            colorHex.textContent = color.value;
        }

        ['rtl', 'ltr'].forEach((dir) => {
            const font = optionFont(fonts[dir]);
            root.style.setProperty(`--logo-font-${dir}`, font.family);
            root.style.setProperty(`--logo-weight-${dir}`, font.weight);
        });

        previews.forEach((preview) => {
            paint(preview, { color: color?.value, background: bg, radius });
            preview.textContent = textFor(preview.dataset.logoSample);
        });
    };

    radios.forEach((radio) => radio.addEventListener('change', () => {
        showPanel();
        render();
    }));
    root.addEventListener('input', render);
    root.addEventListener('change', render);

    showPanel();
    render();
}

export default function initLogoBuilder(scope = document) {
    bindCurrent(scope);
    scope.querySelectorAll('[data-logo-builder]:not([data-logo-bound])').forEach((root) => {
        root.dataset.logoBound = '';
        bind(root);
    });
}

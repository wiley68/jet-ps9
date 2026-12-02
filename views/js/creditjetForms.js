'use strict';

document.querySelectorAll('.jet_container button[data-jet-toggle-for]').forEach((button) => {
    const input = document.getElementById(button.dataset.jetToggleFor);
    const state = button.querySelector('.jet_switch_state');
    button.addEventListener('click', () => {
        const on = input.value !== '1';
        input.value = on ? '1' : '0';
        button.setAttribute('aria-checked', String(on));
        button.classList.toggle('is-on', on);
        state.textContent = on ? button.dataset.jetLabelOn : button.dataset.jetLabelOff;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
});

document.querySelectorAll('.jet_container [data-jet-merchant-required]').forEach((marker) => {
    const recipient = document.getElementById('creditjet_functional_jet_email');
    const merchant = document.getElementById(marker.parentElement.htmlFor);
    recipient.addEventListener('input', () => {
        const required = /[^ \t]/.test(recipient.value);
        marker.hidden = !required;
        merchant.setAttribute('aria-required', String(required));
    });
});

document.querySelectorAll('.jet_container [data-jet-visual]').forEach((design) => {
    const type = design.querySelector('[data-jet-button-type]');
    const preview = design.querySelector('[data-jet-preview]');
    const summary = design.querySelector('[data-jet-palette-summary]');
    const syncVisibility = () => {
        const wide = type.value === 'wide';
        design.querySelector('[data-jet-standard-only]').hidden = wide;
        design.querySelectorAll('[data-jet-wide-only]').forEach((element) => { element.hidden = !wide; });
    };
    type.addEventListener('change', syncVisibility);
    syncVisibility();

    const syncPalette = () => {
        const selected = design.querySelector('.jet_scheme_radio:checked');
        if (selected) {
            const palette = selected.closest('[data-jet-palette]');
            for (const property of Array.from(palette.style)) {
                preview.style.setProperty(property, palette.style.getPropertyValue(property));
            }
            summary.textContent = palette.dataset.jetPalette;
        }
    };
    design.querySelectorAll('.jet_scheme_radio').forEach((radio) => radio.addEventListener('change', syncPalette));
    syncPalette();

    preview.querySelectorAll('[data-jet-preview-label]').forEach((label) => {
        const input = document.getElementById(label.dataset.jetPreviewLabel);
        const syncLabel = () => { label.textContent = input.value || label.dataset.default; };
        input.addEventListener('input', syncLabel);
        syncLabel();
    });

    const logo = document.getElementById('creditjet_visual_jet_btn_logo');
    const syncLogo = () => {
        preview.querySelectorAll('[data-jet-preview-logo]').forEach((image) => { image.hidden = logo.value !== '1'; });
    };
    logo.addEventListener('change', syncLogo);
    logo.addEventListener('input', syncLogo);
    syncLogo();

    design.querySelectorAll('[data-jet-size]').forEach((number) => {
        const range = document.getElementById(number.id + '_range');
        const syncSize = (input, keepNumber = false) => {
            const parsed = Number.parseInt(input.value, 10);
            const value = Number.isNaN(parsed) ? Number(number.dataset.default) :
                Math.min(Number(number.max), Math.max(Number(number.min), parsed));
            if (!keepNumber) {
                number.value = value;
            }
            range.value = value;
            preview.style.setProperty(number.dataset.jetSize, value + 'px');
        };
        syncSize(number);
        number.addEventListener('input', () => syncSize(number, true));
        number.addEventListener('change', () => syncSize(number));
        range.addEventListener('input', () => syncSize(range));
    });
});

document.querySelectorAll('.jet_container [role="tablist"]').forEach((list) => {
    const tabs = Array.from(list.querySelectorAll('[role="tab"]'));
    list.addEventListener('keydown', (event) => {
        const index = tabs.indexOf(event.target);
        if (index < 0) {
            return;
        }

        const next = {
            ArrowLeft: (index + tabs.length - 1) % tabs.length,
            ArrowRight: (index + 1) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[event.key];
        if (next !== undefined) {
            event.preventDefault();
            tabs[next].focus();
        }
    });
});

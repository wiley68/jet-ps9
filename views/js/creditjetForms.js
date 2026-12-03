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
    const recipient = document.getElementById('creditjet_settings_jet_email');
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
    const card = document.getElementById('creditjet_settings_jet_card_in');
    const cardPreview = preview.querySelector('[data-jet-card-preview]');
    const syncCardPreview = () => { cardPreview.hidden = card.value !== '1'; };
    card.addEventListener('change', syncCardPreview);
    syncCardPreview();

    const syncVisibility = () => {
        const wide = type.value === 'wide';
        design.querySelector('[data-jet-standard-only]').hidden = wide;
        design.querySelectorAll('[data-jet-wide-only]').forEach((element) => {
            element.hidden = !wide && !element.hasAttribute('data-jet-reveal-invalid');
        });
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

    const logo = document.getElementById('creditjet_settings_jet_btn_logo');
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
        syncSize(number, true);
        number.addEventListener('input', () => syncSize(number, true));
        number.addEventListener('change', () => syncSize(number));
        range.addEventListener('input', () => syncSize(range));
    });
});

const settings = document.getElementById('creditjet-settings');
if (settings) {
    const container = settings.closest('.jet_container');
    const list = container.querySelector('[role="tablist"]');
    const tabs = Array.from(list.querySelectorAll('[role="tab"]'));
    const activate = (tab) => {
        for (const item of tabs) {
            const active = item === tab;
            item.setAttribute('aria-selected', String(active));
            item.tabIndex = active ? 0 : -1;
            item.classList.toggle('is-active', active);
            document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
        }
        settings.action = tab.href;
    };
    activate(tabs.find((tab) => tab.getAttribute('aria-selected') === 'true'));
    for (const tab of tabs) {
        tab.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            activate(tab);
        });
    }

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
        if (event.key === ' ') {
            event.preventDefault();
            activate(tabs[index]);
        } else if (next !== undefined) {
            event.preventDefault();
            tabs[next].focus();
        }
    });

    document.querySelectorAll('[data-jet-error-tab]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const tab = tabs.find((item) => item.dataset.jetTab === link.dataset.jetErrorTab);
            const field = document.getElementById(link.hash.slice(1));
            if (!tab || !field) return;
            event.preventDefault();
            activate(tab);
            field.focus();
        });
    });

    const snapshot = () => JSON.stringify(Array.from(new FormData(settings)));
    const original = snapshot();
    const isDirty = () => settings.dataset.jetSettingsPending === '1' || snapshot() !== original;
    const confirmLeaving = () => !isDirty() || window.confirm(
        'Имате незаписани промени в настройките. Ако продължите, те ще бъдат загубени.'
    );
    let leaving = false;
    window.addEventListener('beforeunload', (event) => {
        if (!leaving && isDirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    window.addEventListener('pageshow', () => { leaving = false; });

    container.addEventListener('submit', (event) => {
        if (event.target !== settings && !confirmLeaving()) {
            event.preventDefault();
            return;
        }
        if (event.target.id === 'creditjet-reset-design') {
            event.target.elements.jet_button_type.value = settings.elements['creditjet_settings[jet_button_type]'].value;
        }
        leaving = true;
        queueMicrotask(() => { if (event.defaultPrevented) leaving = false; });
    });
    const filters = document.getElementById('creditjet-panel-filters');
    filters.addEventListener('click', (event) => {
        if (event.target.closest('a') && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            if (!confirmLeaving()) {
                event.preventDefault();
                return;
            }
            leaving = true;
            queueMicrotask(() => { if (event.defaultPrevented) leaving = false; });
        }
    });
}

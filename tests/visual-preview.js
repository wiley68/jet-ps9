/* Browser assertions for the offline pages rendered by the native Twig and Smarty fixtures. */
(() => {
    const assert = (condition, message) => {
        if (!condition) throw new Error(message);
    };
    const byId = (id) => document.getElementById(id);
    const fire = (element, type) => element.dispatchEvent(new Event(type, { bubbles: true }));
    const visible = (element) => getComputedStyle(element).display !== 'none';
    const getField = (name) => byId('creditjet_settings_' + name);
    const activeTab = () => document.querySelector('[data-jet-tab][aria-selected="true"]').dataset.jetTab;
    const openTab = (name) => document.querySelector('[data-jet-tab="' + name + '"]').click();

    const checkUnified = () => {
        const form = byId('creditjet-settings');
        const initialTab = activeTab();
        const initialMerchant = getField('jet_id').value;
        const initialFont = getField('jet_btn_font').value;
        const initialStatus = getField('jet_status_in').value;
        const save = document.querySelector('button[form="creditjet-settings"]');

        openTab('management');
        const managementTab = document.querySelector('[data-jet-tab="management"]');
        managementTab.focus();
        managementTab.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
        assert(document.activeElement.dataset.jetTab === 'functional', 'Keyboard tab focus');
        byId(getField('jet_status_in').id + '_switch').click();
        openTab('functional');
        getField('jet_id').value = 'Несъхранен идентификатор';
        openTab('visual');
        getField('jet_btn_font').value = '37';
        let submissions = 0;
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const data = new FormData(form);
            assert(data.get('creditjet_settings[jet_status_in]') !== initialStatus
                && data.get('creditjet_settings[jet_id]') === 'Несъхранен идентификатор'
                && data.get('creditjet_settings[jet_btn_font]') === '37'
                && !data.has('creditjet_filter[jet_product_id]'), 'Incomplete global submission');
            submissions++;
        }, { once: true });
        openTab('filters');
        save.click();
        assert(submissions === 1 && activeTab() === 'filters' && form.action.endsWith('?tab=filters'),
            'An inactive numeric constraint or incomplete filter blocked global save');

        const confirm = window.confirm;
        let warnings = 0;
        window.confirm = () => { warnings++; return false; };
        try {
            const filter = byId('creditjet-panel-filters').querySelector('form');
            const reset = byId('creditjet-reset-design');
            for (const independentForm of [filter, reset]) {
                assert(!independentForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })),
                    'Separate action discarded a draft without confirmation');
            }
            assert(warnings === 2, 'Expected one warning per independent action');
        } finally {
            window.confirm = confirm;
        }
        openTab('management');
        byId(getField('jet_status_in').id + '_switch').click();
        getField('jet_id').value = initialMerchant;
        getField('jet_btn_font').value = initialFont;
        openTab(initialTab);
    };

    const checkErrorNavigation = () => {
        const summary = byId('creditjet-errors');
        summary.querySelector('[data-jet-error-tab="visual"]').click();
        assert(activeTab() === 'visual' && document.activeElement === getField('jet_btn_font')
            && getField('jet_btn_font').getAttribute('aria-invalid') === 'true'
            && getField('jet_btn_font').value === '37', 'Visual error navigation or draft');
        summary.querySelector('[data-jet-error-tab="functional"]').click();
        assert(activeTab() === 'functional' && document.activeElement === getField('jet_id'),
            'Inactive functional error did not focus the field');
    };

    const checkVisual = () => {
        const type = getField('jet_button_type');
        const preview = document.querySelector('[data-jet-preview]');
        const standard = document.querySelector('[data-jet-standard-only]');
        const elements = [...document.querySelectorAll('[data-jet-wide-only]')];
        const getProperty = (property) => preview.style.getPropertyValue(property);
        assert(visible(standard) && standard.naturalWidth > 0
            && elements.every((element) => !visible(element)), 'Standard mode visibility or asset');
        type.value = 'wide';
        fire(type, 'change');
        assert(!visible(standard) && elements.every(visible), 'Custom mode visibility');
        const labels = [...preview.querySelectorAll('[data-jet-preview-label]')];
        const logos = [...preview.querySelectorAll('[data-jet-preview-logo]')];
        const buttons = [...preview.querySelectorAll('button')];
        assert(labels.length === 2 && logos.every((img) => img.naturalWidth > 0)
            && buttons.every((button) => button.getBoundingClientRect().height === 50), 'Initial Regular and Card preview');
        const radioOptions = [...document.querySelectorAll('.jet_scheme_radio')];
        const summary = document.querySelector('[data-jet-palette-summary]');
        assert(radioOptions.length === 7, 'Palette count');
        for (const radio of radioOptions) {
            radio.click();
            const tile = radio.closest('[data-jet-palette]');
            assert(summary.textContent === tile.dataset.jetPalette
                && Array.from(tile.style).every((property) => getProperty(property) === tile.style.getPropertyValue(property)),
            'Palette ' + radio.value);
        }
        const regularText = getField('jet_btn_text');
        const cardText = getField('jet_btn_text_card');
        const marker = '<img data-visual-injection>';
        regularText.value = marker;
        cardText.value = 'Надпис за карта';
        fire(regularText, 'input');
        fire(cardText, 'input');
        assert(labels[0].textContent === marker && labels[1].textContent === cardText.value
            && !document.querySelector('[data-visual-injection]'), 'Plain text and independent preview labels');
        regularText.value = '';
        fire(regularText, 'input');
        assert(labels[0].textContent === labels[0].dataset.default, 'Empty label preview fallback');
        const logoSwitch = byId(getField('jet_btn_logo').id + '_switch');
        logoSwitch.click();
        assert(logos.every((img) => !visible(img)) && logoSwitch.getAttribute('aria-checked') === 'false', 'Logo OFF');
        logoSwitch.click();
        assert(logos.every(visible) && logoSwitch.getAttribute('aria-checked') === 'true', 'Logo ON');

        for (const name of ['jet_btn_max_width', 'jet_btn_round', 'jet_btn_font']) {
            const number = getField(name);
            const range = byId(number.id + '_range');
            assert(number.nextElementSibling === range && range.nextElementSibling.id === number.id + '_help',
                'Number, slider and help order for ' + name);
            assert(range.value === number.dataset.default, 'Slider default for ' + name);
            range.value = range.min;
            fire(range, 'input');
            assert(number.value === number.min && getProperty(number.dataset.jetSize) === number.min + 'px', 'Slider minimum for ' + name);
            number.value = number.max;
            fire(number, 'input');
            assert(range.value === range.max && getProperty(number.dataset.jetSize) === number.max + 'px', 'Number maximum for ' + name);
            number.value = String(Number(number.max) + 1);
            fire(number, 'input');
            assert(number.value !== number.max && range.value === range.max, 'Number while typing for ' + name);
            fire(number, 'change');
            assert(number.value === number.max, 'Commit and clamp for ' + name);
            number.value = '';
            fire(number, 'change');
            assert(number.value === number.dataset.default && range.value === number.value, 'Empty number fallback for ' + name);
        }
        type.value = 'standard';
        fire(type, 'change');
        assert(elements.every((element) => !visible(element)), 'Switch back to Standard');
        type.value = 'wide';
        fire(type, 'change');
        assert(labels[1].textContent === cardText.value && radioOptions[6].checked, 'Draft survives live switching');
        regularText.value = labels[0].dataset.default;
        cardText.value = labels[1].dataset.default;
        fire(regularText, 'input');
        fire(cardText, 'input');
        radioOptions[2].click();
        assert(getComputedStyle(buttons[0]).backgroundColor === 'rgb(30, 41, 59)'
            && getComputedStyle(buttons[0]).borderRadius === '16px'
            && getComputedStyle(labels[0]).fontSize === '14px', 'Rendered Dark palette or size');
    };

    const checkMerchant = () => {
        const marker = document.querySelector('[data-jet-merchant-required]');
        const id = getField('jet_id');
        const email = getField('jet_email');
        assert(visible(marker) && id.getAttribute('aria-required') === 'true', 'Automatic merchant marker');
        email.value = ' ';
        fire(email, 'input');
        assert(!visible(marker) && id.getAttribute('aria-required') === 'false', 'Manual merchant marker');
        email.value = 'bank@example.test';
        fire(email, 'input');
        assert(visible(marker) && id.getAttribute('aria-required') === 'true', 'Automatic merchant marker restored');
    };

    const checkFilters = () => {
        for (const column of document.querySelectorAll('.jet_filter_actions')) {
            const [edit, remove] = [...column.querySelectorAll('.btn')].map((btn) => btn.getBoundingClientRect());
            assert(edit.width === remove.width && edit.height === remove.height && edit.left === remove.left
                && Math.abs(remove.top - edit.bottom - 6) < 0.1, 'Uneven filter actions');
        }
    };

    const checkStorefront = () => {
        const { page, requests } = window.jetVisualFixture;
        const popup = byId('jet-product-popup-container');
        const regular = byId('btn_jet');
        const card = byId('btn_jet_card');
        const controls = [regular, card];
        assert(controls.every((button) => button.tagName === 'BUTTON' && visible(button)
            && getComputedStyle(button).backgroundColor === 'rgb(255, 255, 255)'
            && getComputedStyle(button).borderColor === 'rgb(22, 101, 52)'
            && getComputedStyle(button).borderRadius === '16px'
            && getComputedStyle(button.querySelector('.jet_wide_button_label')).fontSize === '14px'
            && button.getBoundingClientRect().height === 50
            && button.querySelector('img').naturalWidth > 0), 'Storefront button styling or logo');

        controls.forEach((button, channel) => {
            const count = requests.length;
            button.click();
            const request = requests.at(-1);
            assert(visible(popup) && requests.length === count + 1
                && request.jet_context === page && Number(request.jet_card) === channel,
            'Storefront click, channel, popup or duplicate handler');
        });
        byId('close_jetcredit').click();
        assert(!visible(popup) && document.querySelectorAll('#jet-product-popup-container').length === 1,
            'Storefront popup did not close or was duplicated');
    };

    const run = () => {
        try {
            if (byId('creditjet-errors')) {
                checkErrorNavigation();
            } else if (byId('creditjet-settings')) {
                checkUnified();
                if (activeTab() === 'visual') {
                    checkVisual();
                    assert(document.documentElement.scrollWidth <= document.documentElement.clientWidth, 'Visual settings overflow');
                } else if (activeTab() === 'functional') {
                    checkMerchant();
                } else {
                    checkFilters();
                }
            } else if (window.jetVisualFixture) {
                checkStorefront();
            } else {
                checkFilters();
            }
            document.body.dataset.jetBrowserResult = 'pass';
        } catch (error) {
            document.body.dataset.jetBrowserResult = 'fail';
            document.body.dataset.jetBrowserError = error.message;
        }
    };
    window.addEventListener('load', () => {
        if (window.jetVisualFixture) {
            jQuery(run);
        } else {
            run();
        }
    });
})();

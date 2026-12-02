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

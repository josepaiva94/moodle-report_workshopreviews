// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
// Progressive enhancement only. A plain form submission also selects a level without JavaScript.
(() => {
    const start = () => {
        const panel = document.querySelector('#wr-simulator');
        const form = panel?.querySelector('#wr-sim-form');
        if (!form) {
            return;
        }
        const mode = form.elements.namedItem('mode');
        const input = form.elements.namedItem('value');
        const field = input.closest('label');
        const update = () => {
            const option = mode.selectedOptions[0];
            form.querySelector('#wr-sim-hint').textContent = option.dataset.hint;
            field.querySelector('span').textContent = option.dataset.prompt;
            field.hidden = input.disabled = !option.dataset.prompt;
            input.required = !input.disabled;
            input.inputMode = mode.value === 'moderate' ? 'decimal' : 'numeric';
        };
        mode.addEventListener('change', () => {
            input.value = mode.value === 'weight' ? '0' : '';
            update();
        });
        update();

        const buttons = panel.querySelectorAll('button[name="detail"]');
        buttons.forEach(button => button.addEventListener('click', event => {
            event.preventDefault();
            form.elements.namedItem('level').value = button.value;
            panel.querySelectorAll('[data-mean]').forEach(mean => {
                mean.hidden = mean.dataset.mean !== button.value;
            });
            buttons.forEach(item => {
                const active = item === button;
                item.setAttribute('aria-pressed', String(active));
                item.closest('tr').classList.toggle('is-selected', active);
                document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
            });
            const detail = document.getElementById(button.getAttribute('aria-controls'));
            panel.querySelector('#wr-sim-status').textContent = detail.querySelector('h3').textContent +
                ' · ' + (detail.querySelector('.wr-sim-equation')?.innerText || detail.querySelector('p').textContent);
        }));
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();

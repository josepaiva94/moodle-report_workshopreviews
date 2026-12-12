// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
// Replies have separate save actions. Guard other unsaved work on the same page.
(() => {
    const start = () => {
        const panel = document.querySelector('[data-wr-responses]');
        if (!panel) {
            return;
        }
        const dirty = new Set();
        const warn = event => {
            if (dirty.size) {
                event.preventDefault();
                event.returnValue = true;
            }
        };
        panel.querySelectorAll('form').forEach(form => {
            const original = new URLSearchParams(new FormData(form)).toString();
            form.addEventListener('input', () => {
                const modified = original !== new URLSearchParams(new FormData(form)).toString();
                if (modified) {
                    dirty.add(form);
                } else {
                    dirty.delete(form);
                }
                const badge = form.closest('details').querySelector('.wr-saved');
                if (badge) {
                    badge.hidden = modified;
                }
            });
            form.addEventListener('submit', event => {
                const other = Array.from(dirty).some(f => f !== form);
                if (other && !window.confirm(panel.dataset.confirm)) {
                    event.preventDefault();
                    return;
                }
                window.removeEventListener('beforeunload', warn);
            });
        });
        window.addEventListener('beforeunload', warn);
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {once: true});
    } else {
        start();
    }
})();

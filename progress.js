// SPDX-FileCopyrightText: 2026 José Carlos Paiva
// SPDX-License-Identifier: MIT OR GPL-3.0-or-later
// Keep open filter forms intact. Never replace the focused table or a user's selection.
(() => {
    const start = () => {
        const panel = document.querySelector('#wr-summary[data-progress]');
        if (!panel) {
            return;
        }
        let busy = false;
        const update = async() => {
            if (document.hidden || busy) {
                return;
            }
            busy = true;
            try {
                const response = await fetch(panel.dataset.progress, {cache: 'no-store', credentials: 'same-origin'});
                const data = await response.json();
                if (!response.ok || !data.counts) {
                    return;
                }
                panel.querySelectorAll('a[data-metric]').forEach(link => {
                    const key = link.dataset.metric;
                    const count = data.counts[key];
                    const value = link.querySelector('strong');
                    if (Number.isInteger(count) && value.textContent !== String(count)) {
                        value.textContent = count;
                        const alert = ['pending', 'missing', 'short', 'uncovered'].includes(key);
                        link.classList.toggle('wr-attention', alert && count > 0);
                        panel.querySelector('.wr-feedback').hidden = false;
                    }
                });
                panel.querySelector('progress').value = data.percent;
                panel.querySelector('.wr-line span').textContent = data.complete;
            } catch {
                // Preserve the last successful snapshot during a network interruption.
            } finally {
                busy = false;
            }
        };
        window.setInterval(update, 30000);
        document.addEventListener('visibilitychange', update);
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, {once: true});
    } else {
        start();
    }
})();

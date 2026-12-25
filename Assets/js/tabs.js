// The server decides which version of a page to serve. Only share the mode, never a URL or draft.
(function () {
    'use strict';
    const base = new URL(document.currentScript.src).pathname;
    document.addEventListener('DOMContentLoaded', function () {
        const curtain = document.getElementById('veil-draft');
        if (!curtain) return;

        // Harbor's hidden return_to may contain a masked search term. Restore it only in transit.
        document.addEventListener('formdata', function (event) {
            if (event.target.matches('form[data-slot="user-menu-appearance"]') && event.formData.has('return_to')) {
                event.formData.set('return_to', location.pathname + location.search);
            }
        });

        const key = base + ':' + curtain.dataset.user;
        const mode = document.documentElement.dataset.veil || 'off';
        const edits = new Set();
        function remember(event) {
            const field = event.target;
            if (field.isContentEditable || field.matches('input:not([type=hidden]), textarea, select')) {
                edits.add(field);
            }
        }
        document.addEventListener('input', remember, true);
        document.addEventListener('change', remember, true);
        curtain.addEventListener('cancel', event => event.preventDefault());

        function sync(next) {
            if (next !== 'on' && next !== 'off') return;
            if (next === mode) {
                if (curtain.open) curtain.close();
                return;
            }
            if (!curtain.open) curtain.showModal();
            if (![...edits].some(field => field.isConnected)) location.reload();
        }

        try {
            localStorage.setItem(key, mode);
            window.addEventListener('storage', event => {
                if (event.key === key) sync(event.newValue);
            });
            window.addEventListener('pageshow', event => {
                if (event.persisted) sync(localStorage.getItem(key));
            });
        } catch (_) {
            // When browser storage is disabled, the toggle still works in this tab.
        }
    });
}());

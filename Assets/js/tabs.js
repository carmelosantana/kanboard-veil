// The server decides which version of a page to serve. Only share the mode and its revision, never a URL or draft.
(function () {
    'use strict';
    const base = new URL(document.currentScript.src).pathname;
    document.addEventListener('DOMContentLoaded', function () {
        const curtain = document.getElementById('veil-draft');
        if (!curtain) return;

        const mode = document.documentElement.dataset.veil || 'off';
        const mine = {revision: Number(curtain.dataset.veilRevision) || 0, mode: mode};

        // Harbor's hidden return_to may contain a masked search term. Restore it only in transit. The form is known
        // by its buttons' addresses, because a saved word can mask its data-slot.
        document.addEventListener('formdata', function (event) {
            if (mode === 'on' && event.formData.has('return_to') && event.target.querySelector('button[formaction]')) {
                event.formData.set('return_to', location.pathname + location.search);
            }
        });

        const key = base + ':' + curtain.dataset.veilUser;
        const title = document.title;
        const edits = new Set();
        let seen = mine.revision;
        function remember(event) {
            const field = event.target;
            if (field.isContentEditable || field.matches('input:not([type=hidden]), textarea, select')) {
                edits.add(field);
            }
        }
        document.addEventListener('input', remember, true);
        document.addEventListener('change', remember, true);
        curtain.addEventListener('cancel', event => event.preventDefault());

        function read(text) {
            try {
                const value = JSON.parse(text);
                return Number.isSafeInteger(value.revision) && ['on', 'off'].includes(value.mode) ? value : null;
            } catch (_) {
                return null;
            }
        }

        // A page that took long to load can announce a mode that has changed since, so older revisions are ignored.
        function sync(next) {
            if (!next || next.revision <= seen) return;
            seen = next.revision;
            if (next.mode === mode) {
                if (curtain.open) {
                    curtain.close();
                    document.title = title;
                }
                return;
            }
            if (!curtain.open) curtain.showModal();
            // The browser shows the title outside the page, where the curtain does not reach.
            document.title = curtain.dataset.title;
            if (![...edits].some(field => field.isConnected)) location.reload();
        }

        try {
            window.addEventListener('storage', event => {
                if (event.key === key) sync(read(event.newValue));
            });
            window.addEventListener('pageshow', event => {
                if (event.persisted) sync(read(localStorage.getItem(key)));
            });
            const last = read(localStorage.getItem(key));
            const behind = last && last.revision > mine.revision;
            if (behind && last.mode === mode) {
                seen = last.revision;
            } else if (behind && sessionStorage.getItem(key) !== String(last.revision)) {
                // Reload once for this revision. If the server still answers with an older one, it is right.
                sessionStorage.setItem(key, String(last.revision));
                sync(last);
            } else {
                sessionStorage.removeItem(key);
                localStorage.setItem(key, JSON.stringify(mine));
            }
        } catch (_) {
            // When browser storage is disabled, the toggle still works in this tab.
        }
    });
}());

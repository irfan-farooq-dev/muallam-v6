/**
 * Site dialogs with SweetAlert2 (public/vendor/sweetalert2), in place of the browser's confirm() and prompt().
 *
 * Forms ask before they submit with data attributes:
 *   <form data-confirm="Delete this post? This cannot be undone.">
 *   data-confirm-title="…"      optional heading (the message then shows under it)
 *   data-confirm-button="…"     optional label of the confirm button (default: the clicked button's text)
 *   data-confirm-tone="danger"  red confirm button; by default it is red for words like delete, remove or cancel
 *   data-confirm-when="delete"  ask only when the clicked submit button has this value (bulk actions)
 *
 * Scripts can call: await confirmDialog('Message', { button: 'Leave' }) → true / false,
 * and showCopyDialog(text) when the clipboard can't be used.
 * Dark colours come from css/theme-dark.css ([data-bs-theme="dark"] .swal2-container).
 */
(function () {
    const dangerWords = /\b(delete|remove|revoke|cancel|archive|leave|withdraw|reject|unpublish|turn this link off)\b/i;

    function hasSwal() {
        return typeof window.Swal !== 'undefined';
    }

    window.confirmDialog = async function (message, options = {}) {
        if (!hasSwal()) {
            return window.confirm(message);
        }

        const isDanger = options.tone ? options.tone === 'danger' : dangerWords.test(message);
        const result = await window.Swal.fire({
            icon: isDanger ? 'warning' : 'question',
            title: options.title || message,
            text: options.title ? message : undefined,
            showCancelButton: true,
            confirmButtonText: options.button || 'Yes, continue',
            cancelButtonText: options.cancel || 'Cancel',
            reverseButtons: true,
            focusCancel: isDanger,
            customClass: {
                confirmButton: isDanger ? 'btn btn-danger' : 'btn btn-primary',
                cancelButton: 'btn btn-outline-secondary',
                actions: 'gap-2',
                title: options.title ? '' : 'fs-5',
            },
            buttonsStyling: false,
        });

        return result.isConfirmed === true;
    };

    window.showCopyDialog = function (text, title = 'Copy this') {
        if (!hasSwal()) {
            window.prompt(title + ':', text);
            return;
        }

        window.Swal.fire({
            title: title,
            input: 'text',
            inputValue: text,
            inputAttributes: { readonly: 'readonly', 'aria-label': title },
            text: 'Select the text and copy it (Ctrl+C, or long-press on a phone).',
            confirmButtonText: 'Done',
            customClass: { confirmButton: 'btn btn-primary' },
            buttonsStyling: false,
            didOpen: (popup) => popup.querySelector('input')?.select(),
        });
    };

    /**
     * The confirm button repeats the clicked button ("Delete", "Leave the course"); for icon-only buttons
     * it uses the message's first word when that is an action such as Delete or Remove.
     */
    function buttonLabel(submitter, message) {
        const label = (submitter?.textContent || '').replace(/\s+/g, ' ').trim();

        if (label !== '' && label.length <= 30) {
            return label;
        }

        const firstWord = (message.match(/^\w+/) || [''])[0];

        return dangerWords.test(firstWord) ? firstWord : null;
    }

    document.addEventListener('submit', async (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) {
            return;
        }

        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }

        const submitter = event.submitter || null;

        if (form.dataset.confirmWhen && submitter?.value !== form.dataset.confirmWhen) {
            return;
        }

        event.preventDefault();

        const confirmed = await window.confirmDialog(form.dataset.confirm, {
            title: form.dataset.confirmTitle,
            button: form.dataset.confirmButton || buttonLabel(submitter, form.dataset.confirm),
            tone: form.dataset.confirmTone,
        });

        if (!confirmed) {
            return;
        }

        form.dataset.confirmed = '1';

        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
        } else {
            form.submit();
        }
    });
})();

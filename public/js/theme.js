/**
 * Light / dark / system theme for signed-in members, on every site page (not the admin panel).
 * The saved choice comes from the account: the layout prints it as <html data-theme-choice="…">
 * (and data-bs-theme for light/dark). This script, loaded in <head>, resolves "system" from the
 * device setting before the page is drawn and follows changes to it.
 * The theme buttons (x-theme-choices) switch at once and save to the account in the background.
 */
(function () {
    const root = document.documentElement;
    const choices = ['light', 'dark', 'system'];
    const darkQuery = window.matchMedia('(prefers-color-scheme: dark)');

    function currentChoice() {
        return choices.includes(root.dataset.themeChoice) ? root.dataset.themeChoice : 'system';
    }

    function apply(choice) {
        root.dataset.themeChoice = choice;
        root.setAttribute('data-bs-theme', choice === 'system' ? (darkQuery.matches ? 'dark' : 'light') : choice);

        document.querySelectorAll('[data-theme-choice]').forEach((button) => {
            if (button === root) {
                return;
            }

            const isActive = button.dataset.themeChoice === choice;
            button.classList.toggle('active', isActive);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    apply(currentChoice());

    darkQuery.addEventListener('change', () => {
        if (currentChoice() === 'system') {
            apply('system');
        }
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-theme-choice]');

        if (!button || !button.form) {
            return;
        }

        event.preventDefault();
        apply(button.dataset.themeChoice);

        fetch(button.form.action, {
            method: 'PATCH',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify({ theme: button.dataset.themeChoice }),
        }).catch(() => {
            // Offline or blocked: the page still shows the choice; it is saved next time it works.
        });
    });
})();

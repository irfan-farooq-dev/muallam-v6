/**
 * Light / dark / system theme on every site page (not the admin panel).
 * The layout prints the choice as <html data-theme-choice="…"> (and data-bs-theme for light/dark):
 * a member's account setting, or for guests this browser's last choice from the muallam_theme cookie.
 * This script, loaded in <head>, resolves "system" from the device setting before the page is drawn,
 * follows changes to it, and keeps the cookie in step so the site looks the same signed in or out.
 * Theme buttons ([data-theme-choice]) switch at once; members' buttons sit in a form and are also saved
 * to the account in the background.
 */
(function () {
    const root = document.documentElement;
    const choices = ['light', 'dark', 'system'];
    const icons = { light: 'bi-sun', dark: 'bi-moon-stars', system: 'bi-circle-half' };
    const darkQuery = window.matchMedia('(prefers-color-scheme: dark)');

    function currentChoice() {
        return choices.includes(root.dataset.themeChoice) ? root.dataset.themeChoice : 'system';
    }

    function remember(choice) {
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `muallam_theme=${choice}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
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

        document.querySelectorAll('[data-theme-icon]').forEach((icon) => {
            icon.classList.remove(...Object.values(icons));
            icon.classList.add(icons[choice]);
        });
    }

    apply(currentChoice());
    remember(currentChoice());

    darkQuery.addEventListener('change', () => {
        if (currentChoice() === 'system') {
            apply('system');
        }
    });

    document.addEventListener('DOMContentLoaded', () => apply(currentChoice()));

    document.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-theme-choice]');

        if (!button) {
            return;
        }

        event.preventDefault();
        apply(button.dataset.themeChoice);
        remember(button.dataset.themeChoice);

        if (!button.form) {
            return;
        }

        fetch(button.form.action, {
            method: 'PATCH',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify({ theme: button.dataset.themeChoice }),
        }).catch(() => {
            // Offline or blocked: the page and this browser keep the choice; the account is updated next time.
        });
    });
})();

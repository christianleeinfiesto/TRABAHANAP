/*
 * TrabaHanap light / dark mode.
 * Load this in <head> (not deferred) so the right theme is applied before the page paints.
 * The choice is saved per browser; with no saved choice the site starts in light mode.
 * (The key name was changed so older saved "dark" choices reset to light.)
 */
(function () {
    var KEY = 'trabahanap-theme-v2';
    var DEFAULT_THEME = 'light';
    var root = document.documentElement;

    function saved() {
        try { return localStorage.getItem(KEY); } catch (e) { return null; }
    }
    function current() {
        return root.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
    }
    function apply(theme) {
        root.setAttribute('data-bs-theme', theme);
        updateButton();
    }

    // 1. Apply immediately (before paint)
    // Light by default; dark only when the user picked it.
    apply(saved() === 'dark' ? 'dark' : DEFAULT_THEME);

    var MOON = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>';
    var SUN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4.5"/><path d="M12 2v2.5M12 19.5V22M4.2 4.2l1.8 1.8M18 18l1.8 1.8M2 12h2.5M19.5 12H22M4.2 19.8L6 18M18 6l1.8-1.8"/></svg>';
    var button = null;

    function updateButton() {
        var dark = current() === 'dark';
        // Light / Dark choice buttons on the profile pages
        var choices = document.querySelectorAll('[data-theme-choice]');
        for (var i = 0; i < choices.length; i++) {
            var on = choices[i].getAttribute('data-theme-choice') === current();
            choices[i].classList.toggle('active', on);
            choices[i].setAttribute('aria-pressed', on ? 'true' : 'false');
        }
        if (!button) return;
        button.innerHTML = dark ? SUN : MOON;
        var label = dark ? 'Switch to light mode' : 'Switch to dark mode';
        button.setAttribute('aria-label', label);
        button.title = label;
    }

    window.setTheme = function (next) {
        next = next === 'dark' ? 'dark' : 'light';
        try { localStorage.setItem(KEY, next); } catch (e) {}
        apply(next);
        document.dispatchEvent(new CustomEvent('themechange', { detail: { theme: next } }));
    };
    window.toggleTheme = function () {
        window.setTheme(current() === 'dark' ? 'light' : 'dark');
    };

    // 3. Wire up the page once it is ready
    function init() {
        if (document.querySelector('.sidebar')) document.body.classList.add('has-admin-sidebar');
        document.addEventListener('click', function (e) {
            var choice = e.target.closest && e.target.closest('[data-theme-choice]');
            if (choice) window.setTheme(choice.getAttribute('data-theme-choice'));
        });
        // Client and worker pages switch the theme from their profile page instead of a floating button
        if (!/\/modules\/(client|worker|shared)\//.test(location.pathname)) {
            button = document.createElement('button');
            button.type = 'button';
            button.className = 'theme-toggle';
            button.addEventListener('click', window.toggleTheme);
            document.body.appendChild(button);
        }
        updateButton();
        // Enable transitions only after first paint so the page doesn't flash
        setTimeout(function () { root.classList.add('theme-ready'); }, 50);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

    // 4. Pick up workers' SMS replies ("YES 123" / "NO 123") in the background while someone
    //    is logged in (modules/ pages). The server only asks textbee every ~20 seconds.
    var mi = location.pathname.indexOf('/modules/');
    if (mi !== -1 && window.fetch) {
        var syncUrl = location.pathname.slice(0, mi) + '/modules/shared/sms_sync.php';
        var syncSms = function () {
            if (document.hidden) return;
            fetch(syncUrl, { credentials: 'same-origin', cache: 'no-store' }).catch(function () {});
        };
        setTimeout(syncSms, 1500);
        setInterval(syncSms, 30000);
    }
})();

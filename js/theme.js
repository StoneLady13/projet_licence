/* Theme toggle — light/dark avec persistance localStorage */
(function() {
    'use strict';
    const KEY = 'geek-theme';
    const root = document.documentElement;

    function apply(t) {
        if (t === 'dark') root.setAttribute('data-theme', 'dark');
        else root.removeAttribute('data-theme');
    }
    function get() { return localStorage.getItem(KEY) || 'light'; }
    function set(t) { localStorage.setItem(KEY, t); apply(t); }

    // Init au plus tôt (le script est chargé en defer mais on applique direct)
    apply(get());

    window.toggleTheme = function() {
        const cur = get();
        set(cur === 'dark' ? 'light' : 'dark');
    };

    document.addEventListener('DOMContentLoaded', () => {
        const btn = document.getElementById('themeToggle');
        if (btn) btn.addEventListener('click', window.toggleTheme);
    });
})();

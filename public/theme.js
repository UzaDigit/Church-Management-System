/* Light or dark, before the first paint. The person's own choice wins; otherwise it follows the phone or computer. */
(function () {
    var root = document.documentElement; var media = window.matchMedia('(prefers-color-scheme: dark)');
    var saved = function () { try { return localStorage.getItem('kdtc-theme'); } catch (e) { return null; } };
    var set = function (dark) { root.setAttribute('data-bs-theme', dark ? 'dark' : 'light'); };
    var now = function () { var s = saved(); return s ? s === 'dark' : media.matches; };
    set(now());
    media.addEventListener && media.addEventListener('change', function () { set(now()); window.dispatchEvent(new Event('kdtc-theme')); });
    // Paper is always light.
    window.addEventListener('beforeprint', function () { set(false); }); window.addEventListener('afterprint', function () { set(now()); });
    window.kdtcTheme = { dark: now, choose: function (dark) { try { localStorage.setItem('kdtc-theme', dark ? 'dark' : 'light'); } catch (e) { /* private mode */ } set(dark); } };
})();

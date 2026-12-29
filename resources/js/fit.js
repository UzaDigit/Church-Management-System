/** How many cards stand in one row on a computer, so that the last row is as full as possible. options: the allowed numbers, best first. */
export const columns = (n, options) => (n <= Math.min(...options) ? Math.max(1, n) : options.reduce((best, c) => ((c - (n % c)) % c < (best - (n % best)) % best ? c : best)));

/** Scrolls to a part of the page and keeps it there while the parts above it are still loading, for three seconds or until the person scrolls. */
export function bring(el, block = 'start') {
    const go = () => el.scrollIntoView({ block, behavior: 'instant' });
    const watch = new ResizeObserver(go); const own = ['wheel', 'touchstart', 'pointerdown', 'keydown'];
    const stop = () => { watch.disconnect(); clearTimeout(limit); own.forEach((x) => removeEventListener(x, stop)); };
    const limit = setTimeout(stop, 3000); own.forEach((x) => addEventListener(x, stop, { passive: true }));
    go(); watch.observe(document.getElementById('app'));
}

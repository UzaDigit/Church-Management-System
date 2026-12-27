/**
 * Movement on the public page. Each group waits until it is seen, plays once, and is then left alone (data-m: wait, go, done).
 * The looks are in resources/css/motion.css. Nothing is hidden unless this file runs, and never for people who asked for less motion.
 */
const PLAY = {
    line: '#app section h2', fade: '#who .words, #classes .lead, #library .lead, .numbers .head p', curtain: '#who .art, #leaders .head > :first-child, .team ul',
    draw: '#services ul, #serve .depts', lamps: '#classes .weeks', rise: '#who .pillars, #library .stage, #library .singles ul, #programmes .cards, #special .cards, #testimonies .tes, #partner .who, #partner .steps, .numbers dl', meet: '#partner .ways', fill: '#campaign .meter',
};
export function startMotion() {
    const page = document.documentElement;
    page.classList.add('landing');
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) return () => page.classList.remove('landing');
    page.classList.add('moving');
    const timers = new Set();
    const eye = new IntersectionObserver((seen) => seen.forEach(({ target: el, isIntersecting, boundingClientRect: box }) => {
        if (!isIntersecting && box.bottom > 0) return;
        eye.unobserve(el);
        el.dataset.m = isIntersecting ? 'go' : 'done';   // passed by a jump: simply there
        const id = setTimeout(() => { el.dataset.m = 'done'; timers.delete(id); }, 2600); timers.add(id);
    }), { rootMargin: '0px 0px -9% 0px' });
    // Sections arrive as their data does.
    const find = () => Object.entries(PLAY).forEach(([kind, where]) => document.querySelectorAll(where).forEach((el) => { if (!el.dataset.m) { el.dataset.m = 'wait'; el.dataset.play = kind; eye.observe(el); } }));
    const news = new MutationObserver(find); news.observe(document.getElementById('app'), { childList: true, subtree: true }); find();
    // The tent stays behind a little as the page moves up.
    let due = 0; const hero = document.querySelector('.hero');
    const drift = () => { due ||= requestAnimationFrame(() => { due = 0; if (scrollY < innerHeight) hero?.style.setProperty('--drift', `${Math.round(scrollY * 0.16)}px`); }); };
    addEventListener('scroll', drift, { passive: true });
    const sky = new IntersectionObserver(([x]) => hero.toggleAttribute('data-still', !x.isIntersecting)); if (hero) sky.observe(hero);
    return () => { page.classList.remove('landing', 'moving'); eye.disconnect(); news.disconnect(); sky.disconnect(); timers.forEach(clearTimeout); cancelAnimationFrame(due); removeEventListener('scroll', drift); };
}

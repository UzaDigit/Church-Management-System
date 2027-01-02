<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { t } from '../i18n';
/** Five tabs for the whole public page, so that they fit one row of a phone. A tab opens the parts it holds. A part that is not on the page (no library yet, no campaign) is not in the list. */
const GROUPS = [
    ['home', () => t('Home', 'Nyumbani'), []],
    ['about', () => t('About', 'Kuhusu'), [['who', () => t('Who we are', 'Sisi ni nani')], ['leaders', () => t('Our Visionary Leader', 'Kiongozi wetu wa Maono')], ['leadership', () => t('Leadership', 'Uongozi')], ['management', () => t('Management', 'Menejimenti')], ['testimonies', () => t('Testimonies', 'Shuhuda')], ['contacts', () => t('Contacts', 'Mawasiliano')]]],
    ['services', () => t('Services', 'Huduma'), [['services', () => t('All our services', 'Huduma zetu zote')], ['safari', () => t('Salvation journey', 'Safari ya Wokovu')], ['classes', () => t('Classes', 'Madarasa')], ['library', () => t('Library', 'Maktaba')]]],
    ['events', () => t('Events', 'Matukio'), [['programmes', () => t('Events of the week', 'Matukio ya wiki')], ['special', () => t('Special programmes', 'Programu maalum')], ['gallery', () => t('Pictures of events', 'Picha za matukio')]]],
    ['join', () => t('Take part', 'Shiriki'), [['campaign', () => t('Contribute', 'Changia')], ['serve', () => t('Serve', 'Kutumika')], ['partner', () => t('Partners', 'Washirika')]]],
];
const here = ref([]); const now = ref(''); const open = ref(null); const left = ref(0); const bar = ref(null); let watcher;
const tabs = computed(() => GROUPS.map(([key, name, parts]) => ({ key, name, parts: parts.filter(([id]) => here.value.includes(id)) })).filter((g) => g.key === 'home' || g.parts.length));
const shown = computed(() => tabs.value.find((g) => g.key === open.value));
const active = computed(() => tabs.value.find((g) => g.parts.some(([id]) => id === now.value))?.key ?? 'home');
const look = () => { const found = GROUPS.flatMap((g) => g[2].map(([id]) => id)).filter((id) => document.getElementById(id)); if (found.join() !== here.value.join()) { here.value = found; follow(); } };
const follow = () => {
    bar.value?.style.setProperty('--gone', Math.min(1, scrollY / Math.max(1, document.documentElement.scrollHeight - innerHeight)));
    const end = scrollY > 0 && innerHeight + scrollY >= document.documentElement.scrollHeight - 4;
    // By their place on the page, which is not the order of the tabs.
    const tops = here.value.map((id) => [id, document.getElementById(id)?.getBoundingClientRect().top ?? 1e9]).sort((a, b) => a[1] - b[1]);
    now.value = (end ? tops.at(-1)?.[0] : tops.filter((x) => x[1] < 180).at(-1)?.[0]) ?? '';
};
const press = async (g, e) => {
    if (g.key === 'home') { open.value = null; history.replaceState(history.state, '', location.pathname); scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); return; }
    open.value = open.value === g.key ? null : g.key;
    left.value = e.currentTarget.offsetLeft; await nextTick();
};
const away = (e) => { if (open.value && !bar.value?.contains(e.target)) open.value = null; };
const esc = (e) => { if (e.key === 'Escape' && open.value) { bar.value.querySelector(`[data-tab=${open.value}]`)?.focus(); open.value = null; } };
onMounted(() => { look(); watcher = new MutationObserver(look); watcher.observe(document.getElementById('app'), { childList: true, subtree: true }); addEventListener('scroll', follow, { passive: true }); addEventListener('pointerdown', away); addEventListener('keydown', esc); });
onBeforeUnmount(() => { watcher?.disconnect(); removeEventListener('scroll', follow); removeEventListener('pointerdown', away); removeEventListener('keydown', esc); });
</script>

<template>
    <nav ref="bar" class="ribbon" :aria-label="t('Parts of this page', 'Sehemu za ukurasa huu')"><div class="container-xl tabs">
        <button v-for="g in tabs" :key="g.key" type="button" :data-tab="g.key" :class="{ on: active === g.key, open: open === g.key }" :aria-expanded="g.key === 'home' ? undefined : open === g.key" :aria-controls="open === g.key ? 'site-parts' : undefined" @click="press(g, $event)">{{ g.name() }}<svg v-if="g.key !== 'home'" viewBox="0 0 10 6" aria-hidden="true"><path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg></button>
        <div v-if="shown" id="site-parts" class="parts" :style="{ '--left': left + 'px' }"><a v-for="[id, name] in shown.parts" :key="id" :href="`#${id}`" :aria-current="now === id ? 'true' : undefined" @click="open = null">{{ name() }}</a></div>
    </div></nav>
</template>

<style scoped>
.ribbon { position: relative; background: var(--k-deep); } /* How far down the page. */ .ribbon::after { content: ''; position: absolute; left: 0; right: 0; bottom: -3px; height: 3px; background: var(--k-gold); transform: scaleX(var(--gone, 0)); transform-origin: left; }
.tabs { position: relative; display: flex; justify-content: space-between; }
button { display: inline-flex; align-items: center; justify-content: center; gap: .3rem; min-height: 46px; padding: .3rem .25rem 0; border: 0; border-bottom: 4px solid transparent; background: none; color: var(--k-cream); font: inherit; font-size: clamp(.84rem, 3.9vw, 1rem); font-weight: 700; white-space: nowrap; } button svg { width: 9px; height: 6px; flex: none; transition: transform .15s; } .open svg { transform: rotate(180deg); } .on { color: var(--k-gold); border-color: var(--k-gold); } button:focus-visible, a:focus-visible { outline: 3px solid var(--k-gold); outline-offset: -3px; }
.parts { position: absolute; z-index: 5; top: 100%; left: 0; right: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 0 1rem; padding: .4rem 1rem .8rem; background: var(--k-deep); box-shadow: 0 14px 24px rgb(0 0 0 / .35); }
a { display: flex; align-items: center; min-height: 48px; line-height: 1.15; color: var(--k-cream); text-decoration: none; font-weight: 700; border-bottom: 1px solid rgb(244 241 230 / .16); } [aria-current] { color: var(--k-gold); }
@media (hover: hover) { button:hover, a:hover { color: var(--k-gold); } }
@media (min-width: 768px) { .tabs { justify-content: flex-start; gap: 1.6rem; } .parts { left: var(--left); right: auto; min-width: 250px; grid-template-columns: 1fr; border-radius: 0 0 .7rem .7rem; } a:last-child { border: 0; } }
@media (max-width: 350px) { button svg { display: none; } }
@media (prefers-reduced-motion: reduce) { button svg { transition: none; } }
</style>

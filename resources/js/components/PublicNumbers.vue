<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { api, me } from '../store';
import { t } from '../i18n';
/** KDTC in numbers. The figures count up once, when they come into view. */
const rows = ref([]); const part = ref(0); const box = ref(null);
let watcher = null; let frame = 0;
const run = () => { const start = performance.now(); const step = (now) => { const x = Math.min(1, (now - start) / 1400); part.value = 1 - (1 - x) ** 3; if (x < 1) frame = requestAnimationFrame(step); }; frame = requestAnimationFrame(step); };
onMounted(async () => {
    try { rows.value = (await api('POST', 'public/visit')).rows; } catch { return; }
    await nextTick();
    if (!box.value) return;
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) { part.value = 1; return; }
    watcher = new IntersectionObserver((seen) => { if (seen.some((s) => s.isIntersecting)) { watcher.disconnect(); run(); } }, { threshold: 0.25 });
    watcher.observe(box.value);
});
onBeforeUnmount(() => { watcher?.disconnect(); cancelAnimationFrame(frame); });
const shown = (n) => Math.round(n * part.value).toLocaleString('en-US');
</script>

<template>
    <section v-if="rows.length" id="numbers" class="numbers"><div class="container-xl">
        <div class="head"><h2>{{ t('A family that is growing', 'Familia inayokua') }}</h2><p>{{ t('Behind these numbers are people taking a step with Christ. The next one can be you.', 'Nyuma ya namba hizi kuna watu waliopiga hatua na Kristo. Anayefuata anaweza kuwa wewe.') }}</p>
            <RouterLink v-if="!me" class="btn btn-gold btn-lg" to="/register">{{ t('Join them', 'Jiunge nao') }}</RouterLink>
            <RouterLink v-else-if="me.role === 'admin'" class="btn btn-outline-light btn-sm" :to="{ path: '/app/setup', query: { part: 'more' }, hash: '#numbers' }">{{ t('Choose the numbers shown', 'Chagua namba zinazoonekana') }}</RouterLink></div>
        <dl ref="box"><div v-for="(r, i) in rows" :key="r.key" :class="{ first: i === 0 }"><dt>{{ t(r.en, r.sw) }}</dt><dd :aria-label="r.value.toLocaleString('en-US')">{{ shown(r.value) }}</dd></div></dl>
    </div></section>
</template>

<style scoped>
.numbers { padding: clamp(34px, 3.6vw, 54px) 0; background: radial-gradient(120% 140% at 100% 0, #24535c 0, transparent 60%), var(--k-deep); color: var(--k-cream); }
.head h2 { font-size: clamp(34px, 3.8vw, 50px); } .head p { font-size: 1.2rem; line-height: 1.4; color: var(--k-soft); max-width: 26em; margin: .75rem 0 1.4rem; }
dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 1.25rem; margin: 2rem 0 0; } dl > div { display: flex; flex-direction: column-reverse; justify-content: flex-end; padding: 1rem 0 1.4rem; border-top: 1px solid #3f6970; }
dd { margin: 0; font-size: clamp(44px, 5vw, 64px); font-weight: 900; line-height: 1; color: var(--k-gold); font-variant-numeric: lining-nums tabular-nums; } dt { font-weight: 500; font-size: 1.1rem; line-height: 1.25; margin-top: .35rem; }
.first { grid-column: 1 / -1; border-top: 4px solid var(--k-gold); } .first dd { font-size: clamp(84px, 8vw, 118px); line-height: .9; } .first dt { font-size: 1.5rem; font-weight: 800; }
@media (min-width: 992px) { .container-xl { display: grid; grid-template-columns: minmax(0, 3.4fr) minmax(0, 8.6fr); gap: 3rem; align-items: center; } dl { margin: 0; grid-template-columns: 1.25fr repeat(3, minmax(0, 1fr)); gap: 0 1.8rem; } dl > div { padding: .8rem 0 1rem; } dd { font-size: clamp(38px, 3.6vw, 50px); } .first { grid-column: 1; grid-row: 1 / span 3; } }
</style>

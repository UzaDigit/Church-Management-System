<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { t } from '../i18n';
/** Shortcuts to the parts of the public page. A part that is not on the page (no library yet, no campaign) has no shortcut. */
const ALL = [['safari', () => t('Salvation journey', 'Safari ya Wokovu')], ['who', () => t('Who we are', 'Sisi ni nani')], ['leaders', () => t('Our Visionary Leader', 'Kiongozi wetu wa Maono')], ['leadership', () => t('Leadership', 'Uongozi')], ['management', () => t('Management', 'Menejimenti')], ['services', () => t('Services', 'Huduma')], ['classes', () => t('Classes', 'Madarasa')], ['library', () => t('Library', 'Maktaba')], ['programmes', () => t('This week', 'Wiki hii')], ['special', () => t('Programmes', 'Programu')], ['gallery', () => t('Gallery', 'Matukio')], ['testimonies', () => t('Testimonies', 'Shuhuda')], ['campaign', () => t('Contribute', 'Changia')], ['serve', () => t('Serve', 'Kutumika')], ['partner', () => t('Partners', 'Washirika')], ['contacts', () => t('Contacts', 'Mawasiliano')]];
const here = ref([]); const now = ref(''); const bar = ref(null); let watcher;
const look = () => { const found = ALL.filter(([id]) => document.getElementById(id)); if (found.length !== here.value.length) here.value = found; };
const follow = () => {
    bar.value?.parentElement.style.setProperty('--gone', Math.min(1, scrollY / Math.max(1, document.documentElement.scrollHeight - innerHeight)));
    const end = innerHeight + scrollY >= document.documentElement.scrollHeight - 4;
    const passed = here.value.filter(([id]) => document.getElementById(id)?.getBoundingClientRect().top < 180);
    const id = end ? here.value.at(-1)?.[0] : passed.at(-1)?.[0] ?? '';
    if (id === now.value) return; now.value = id;
    nextTick(() => { const a = bar.value?.querySelector('.on'); if (a) bar.value.scrollTo({ left: a.offsetLeft - 60, behavior: 'smooth' }); });
};
onMounted(() => { look(); watcher = new MutationObserver(look); watcher.observe(document.getElementById('app'), { childList: true, subtree: true }); addEventListener('scroll', follow, { passive: true }); });
onBeforeUnmount(() => { watcher?.disconnect(); removeEventListener('scroll', follow); });
</script>

<template>
    <nav class="ribbon" :aria-label="t('Parts of this page', 'Sehemu za ukurasa huu')"><div ref="bar" class="container-xl"><a v-for="[id, name] in here" :key="id" :href="`#${id}`" :class="{ on: now === id }" :aria-current="now === id ? 'true' : undefined">{{ name() }}</a></div></nav>
</template>

<style scoped>
.ribbon { position: relative; background: var(--k-deep); } /* How far down the page. */ .ribbon::after { content: ''; position: absolute; left: 0; right: 0; bottom: -3px; height: 3px; background: var(--k-gold); transform: scaleX(var(--gone, 0)); transform-origin: left; } .ribbon > div { position: relative; display: flex; gap: .3rem; overflow-x: auto; scrollbar-width: none; } .ribbon > div::-webkit-scrollbar { display: none; }
a { flex: none; padding: .65rem .7rem .5rem; color: var(--k-cream); text-decoration: none; font-weight: 700; border-bottom: 4px solid transparent; } @media (hover: hover) { a:hover { color: var(--k-gold); } } .on { color: var(--k-gold); border-color: var(--k-gold); }
</style>

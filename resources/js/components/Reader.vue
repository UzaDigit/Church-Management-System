<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { read } from '../reading';
import { t } from '../i18n';
/** Reads a document inside KDTC: there is no download, print or saving here, and the server refuses the file to anything but this window. */
const props = defineProps({ item: Object });
const emit = defineEmits(['close']);
const el = ref(null); const box = ref(null); const state = ref('loading'); const problem = ref(''); const zoom = ref(1); const at = ref(1); const count = ref(0);
let shown = null; let stop = new AbortController(); let left = false; let before = null;
const open = async () => {
    state.value = 'loading'; stop = new AbortController(); box.value.replaceChildren(); zoom.value = 1;
    try {
        const s = await read(props.item, box.value, stop.signal);
        if (left) { s.stop(); return; }
        shown = s; count.value = s.pages.length; state.value = 'ready';
    } catch (e) {
        if (left || e?.name === 'AbortError') return;
        problem.value = /KDTC|intaneti|internet/.test(e?.message ?? '') ? e.message : t('This document could not be shown. Ask the person who added it to upload it as PDF.', 'Hati hii haikuweza kuonyeshwa. Mwombe aliyeiweka aipakie kama PDF.');
        state.value = 'failed'; box.value.replaceChildren();
    }
};
const larger = async (step) => {
    const area = el.value.querySelector('.area'); const part = area.scrollTop / Math.max(1, area.scrollHeight);
    zoom.value = Math.min(3, Math.max(.75, zoom.value + step)); shown?.zoom(zoom.value); await nextTick(); area.scrollTop = part * area.scrollHeight;
};
const where = (e) => { const mid = e.target.getBoundingClientRect().top + e.target.clientHeight / 2; const n = shown?.pages.findIndex((p) => p.getBoundingClientRect().bottom > mid) ?? -1; at.value = n < 0 ? Math.max(1, count.value) : n + 1; };
// The phone's back button closes the reader and stays on the page.
const back = () => { if (!left) emit('close'); };
const close = () => history.back();
const keys = (e) => {
    if (e.key === 'Escape') { e.preventDefault(); close(); }
    else if ((e.ctrlKey || e.metaKey) && ['s', 'p'].includes(e.key.toLowerCase())) e.preventDefault();
    else if (e.key === 'Tab') { const all = [...el.value.querySelectorAll('button:not(:disabled), a[href], .area')]; const i = all.indexOf(document.activeElement); if (e.shiftKey ? i <= 0 : i === all.length - 1) { e.preventDefault(); all.at(e.shiftKey ? -1 : 0).focus(); } }
};
onMounted(() => {
    before = document.activeElement; history.pushState({ ...history.state, reading: true }, ''); addEventListener('popstate', back); addEventListener('keydown', keys, true);
    document.documentElement.classList.add('reading'); el.value.querySelector('.area').focus(); open();
});
onBeforeUnmount(() => {
    left = true; stop.abort(); shown?.stop(); removeEventListener('popstate', back); removeEventListener('keydown', keys, true);
    document.documentElement.classList.remove('reading'); before?.focus?.();
});
</script>

<template>
    <Teleport to="body"><div ref="el" class="kdtc-reader" role="dialog" aria-modal="true" :aria-label="item.title" @contextmenu.prevent @dragstart.prevent @copy.prevent>
        <header><button type="button" class="out" :aria-label="t('Close', 'Funga')" @click="close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" /></svg></button>
            <div class="name"><b>{{ item.title }}</b><small v-if="state === 'ready' && count > 1" aria-live="off">{{ t(`Page ${at} of ${count}`, `Ukurasa wa ${at} kati ya ${count}`) }}</small></div>
            <template v-if="state === 'ready'"><button type="button" :disabled="zoom <= .75" :aria-label="t('Smaller', 'Punguza')" @click="larger(-.25)">A−</button><button type="button" :disabled="zoom >= 3" :aria-label="t('Larger', 'Kuza')" @click="larger(.25)">A+</button></template></header>
        <div class="area" tabindex="0" @scroll.passive="where">
            <p v-if="state === 'loading'" class="note" role="status"><span class="spinner-border" aria-hidden="true"></span>{{ t('Opening the document…', 'Inafungua hati…') }}</p>
            <div v-if="state === 'failed'" class="note" role="alert"><p>{{ problem }}</p><button type="button" class="btn btn-gold" @click="open">{{ t('Try again', 'Jaribu tena') }}</button></div>
            <div ref="box" class="box"></div>
        </div></div></Teleport>
</template>

<style>
html.reading { overflow: hidden; }
@media print { html.reading body { display: none !important; } }
.kdtc-reader { position: fixed; inset: 0; z-index: 1090; display: flex; flex-direction: column; background: #0f2329; color: #1b2426; user-select: none; -webkit-user-select: none; -webkit-touch-callout: none; }
.kdtc-reader > header { flex: none; display: flex; align-items: center; gap: .4rem; padding: max(.45rem, env(safe-area-inset-top)) .6rem .45rem; background: var(--k-teal); color: var(--k-cream); }
.kdtc-reader > header button { flex: none; min-width: 46px; height: 46px; border: 0; border-radius: .6rem; background: #ffffff1a; color: inherit; font-weight: 800; font-size: 1.05rem; } .kdtc-reader > header button:disabled { opacity: .4; } .kdtc-reader > header .out { background: none; } .kdtc-reader > header .out svg { width: 26px; }
.kdtc-reader .name { flex: 1; min-width: 0; line-height: 1.2; } .kdtc-reader .name b { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .kdtc-reader .name small { color: #c4d5cf; }
.kdtc-reader .area { flex: 1; min-height: 0; overflow: auto; overscroll-behavior: contain; outline-offset: -3px; padding-bottom: env(safe-area-inset-bottom); }
.kdtc-reader .note { color: var(--k-cream); display: grid; justify-items: center; gap: 1rem; padding: 22vh 1.5rem 0; margin: 0 auto; max-width: 34rem; text-align: center; font-size: 1.1rem; }
.kdtc-reader .box { max-width: 900px; margin: 0 auto; } .kdtc-reader .box:has(.sheet) { max-width: none; } .kdtc-reader .box:has(.sheet) .sheet { max-width: calc(900px * var(--grow, 1)); }
.kdtc-reader .sheet { background: #fff; margin: 0 auto 10px; } .kdtc-reader .sheet canvas { display: block; width: 100%; height: 100%; pointer-events: none; }
.kdtc-reader .slides { max-width: 1100px; } .kdtc-reader .slides img { pointer-events: none; }
.kdtc-reader .word { max-width: none; } .kdtc-reader .kdtc-docx-wrapper { background: none; padding: 14px 0; zoom: var(--zoom, 1); min-width: max-content; } .kdtc-reader .kdtc-docx-wrapper > section.kdtc-docx { box-shadow: none; margin-bottom: 14px; }
.kdtc-reader .flow .kdtc-docx-wrapper { padding: 0; min-width: 0; } .kdtc-reader .flow .kdtc-docx-wrapper > section.kdtc-docx { padding: 1.1rem 1rem !important; margin: 0 0 8px; width: 100%; overflow-x: auto; } .kdtc-reader .flow img { max-width: 100%; height: auto; } .kdtc-reader .flow article { min-width: 0; }
.kdtc-reader .tables, .kdtc-reader .plain { background: #fff; padding: 1rem; } .kdtc-reader .tables { max-width: 1200px; min-height: 100%; } .kdtc-reader .tables h3 { font-size: 1.2rem; margin: .4rem 0 .6rem; color: #1b2426; } .kdtc-reader .wide { overflow-x: auto; margin-bottom: 1.4rem; zoom: var(--zoom, 1); } .kdtc-reader td { border: 1px solid #d5dcda; padding: .35rem .55rem; vertical-align: top; min-width: 3rem; max-width: 26rem; overflow-wrap: anywhere; } .kdtc-reader .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.kdtc-reader .plain { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.6; zoom: var(--zoom, 1); min-height: 90vh; }
</style>

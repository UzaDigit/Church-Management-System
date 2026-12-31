<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { read } from '../reading';
import { me, serverNow } from '../store';
import { moment, t } from '../i18n';
/** Reads a document inside KDTC: there is no download, print or saving here, and the server refuses the file to anything but this window.
 * A web page cannot forbid a screenshot. So every page carries the name of the one who reads and the time, and the pages are
 * covered while another program is in front (most screenshot programs on a computer) and when a screenshot key is pressed. */
// own: a report the person is about to download anyway (FilePreview.vue), so nothing is hidden or marked, and the slot holds the download.
const props = defineProps({ item: Object, own: Boolean });
// Inside an open window, because that window keeps the focus to itself.
const home = document.querySelector('.modal.show') ?? 'body'; const guard = (e) => { if (!props.own) e.preventDefault(); };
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
const mark = computed(() => {
    const safe = (x) => String(x).replace(/[<>&"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const at = new Date(serverNow() + 3 * 3600000).toISOString();   // East African time
    const lines = [`${me.value?.name ?? ''} #${me.value?.id ?? ''}`, `KDTC · ${moment(at.slice(0, 16))}`].map(safe);
    const row = (x, y) => `<g transform="rotate(-24 ${x} ${y})" text-anchor="middle" font-family="sans-serif" fill="#7a8587" fill-opacity=".27"><text x="${x}" y="${y}" font-size="17" font-weight="700">${lines[0]}</text><text x="${x}" y="${y + 19}" font-size="13">${lines[1]}</text></g>`;
    return `url("data:image/svg+xml,${encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="330" height="250">${row(165, 125)}</svg>`)}")`;
});
// Straight on the element: waiting for the next drawing would be too late.
const cover = () => props.own || el.value?.classList.add('covered');
const uncover = () => el.value?.classList.remove('covered');
const hidden = () => { if (document.hidden) cover(); };
const released = (e) => { if (!props.own && e.key === 'PrintScreen') { cover(); navigator.clipboard?.writeText(' ').catch(() => {}); } };
const larger = async (step) => {
    const area = el.value.querySelector('.area'); const part = area.scrollTop / Math.max(1, area.scrollHeight);
    zoom.value = Math.min(3, Math.max(.75, zoom.value + step)); shown?.zoom(zoom.value); await nextTick(); area.scrollTop = part * area.scrollHeight;
};
const where = (e) => { const mid = e.target.getBoundingClientRect().top + e.target.clientHeight / 2; const n = shown?.pages.findIndex((p) => p.getBoundingClientRect().bottom > mid) ?? -1; at.value = n < 0 ? Math.max(1, count.value) : n + 1; };
// The phone's back button closes the reader and stays on the page.
const back = () => { if (!left) emit('close'); };
const close = () => history.back();
const keys = (e) => {
    if (!props.own && (e.key === 'PrintScreen' || (e.metaKey && e.shiftKey))) { cover(); if (e.key === 'PrintScreen') e.preventDefault(); return; }
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    else if (!props.own && (e.ctrlKey || e.metaKey) && ['s', 'p', 'c', 'a', 'x'].includes(e.key.toLowerCase())) e.preventDefault();
    else if (e.key === 'Tab') { const all = [...el.value.querySelectorAll('button:not(:disabled), a[href], .area')]; const i = all.indexOf(document.activeElement); if (e.shiftKey ? i <= 0 : i === all.length - 1) { e.preventDefault(); all.at(e.shiftKey ? -1 : 0).focus(); } }
};
onMounted(() => {
    before = document.activeElement; history.pushState({ ...history.state, reading: true }, ''); addEventListener('popstate', back); addEventListener('keydown', keys, true); addEventListener('keyup', released, true); addEventListener('blur', cover); document.addEventListener('visibilitychange', hidden);
    document.documentElement.classList.add('reading'); el.value.querySelector('.area').focus(); open();
});
onBeforeUnmount(() => {
    left = true; stop.abort(); shown?.stop(); removeEventListener('popstate', back); removeEventListener('keydown', keys, true); removeEventListener('keyup', released, true); removeEventListener('blur', cover); document.removeEventListener('visibilitychange', hidden);
    document.documentElement.classList.remove('reading'); before?.focus?.();
});
</script>

<template>
    <Teleport :to="home"><div ref="el" class="kdtc-reader" :class="{ own }" role="dialog" aria-modal="true" :aria-label="item.title" @contextmenu="guard" @dragstart="guard" @copy="guard" @cut="guard" @selectstart="guard">
        <header><button type="button" class="out" :aria-label="t('Close', 'Funga')" @click="close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" /></svg></button>
            <div class="name"><b>{{ item.title }}</b><small v-if="state === 'ready' && count > 1" aria-live="off">{{ t(`Page ${at} of ${count}`, `Ukurasa wa ${at} kati ya ${count}`) }}</small></div>
            <template v-if="state === 'ready'"><button type="button" :disabled="zoom <= .75" :aria-label="t('Smaller', 'Punguza')" @click="larger(-.25)">A−</button><button type="button" :disabled="zoom >= 3" :aria-label="t('Larger', 'Kuza')" @click="larger(.25)">A+</button></template></header>
        <div class="area" tabindex="0" @scroll.passive="where">
            <p v-if="state === 'loading'" class="note" role="status"><span class="spinner-border" aria-hidden="true"></span>{{ t('Opening the document…', 'Inafungua hati…') }}</p>
            <div v-if="state === 'failed'" class="note" role="alert"><p>{{ problem }}</p><button type="button" class="btn btn-gold" @click="open">{{ t('Try again', 'Jaribu tena') }}</button></div>
            <div ref="box" class="box"></div>
        </div>
        <footer v-if="own"><button type="button" class="btn btn-outline-light" @click="close">{{ t('Back', 'Rudi') }}</button><slot /></footer>
        <div v-if="state === 'ready' && !own" class="whose" aria-hidden="true" :style="{ backgroundImage: mark }"></div>
        <button v-if="!own" type="button" class="cover" @click="uncover"><b>{{ t('The document is hidden', 'Hati imefichwa') }}</b><span>{{ t('KDTC documents are for reading here only. Press to continue reading.', 'Hati za KDTC ni za kusoma hapa tu. Bonyeza uendelee kusoma.') }}</span></button></div></Teleport>
</template>

<style>
html.reading { overflow: hidden; }
.kdtc-reader > footer { flex: none; display: flex; justify-content: center; gap: .6rem; padding: .6rem .8rem max(.6rem, env(safe-area-inset-bottom)); background: var(--k-teal); } .kdtc-reader > footer .btn { flex: 0 1 260px; } .kdtc-reader.own { user-select: text; -webkit-user-select: text; } .kdtc-reader.own .kdtc-docx-wrapper { display: flex; flex-direction: column; align-items: center; }
@media print { html.reading body { display: none !important; } }
.kdtc-reader { position: fixed; inset: 0; z-index: 1090; display: flex; flex-direction: column; background: #0f2329; color: #1b2426; user-select: none; -webkit-user-select: none; -webkit-touch-callout: none; }
.kdtc-reader > header { flex: none; display: flex; align-items: center; gap: .4rem; padding: max(.45rem, env(safe-area-inset-top)) .6rem .45rem; background: var(--k-teal); color: var(--k-cream); }
.kdtc-reader > header button { flex: none; min-width: 46px; height: 46px; border: 0; border-radius: .6rem; background: #ffffff1a; color: inherit; font-weight: 800; font-size: 1.05rem; } .kdtc-reader > header button:disabled { opacity: .4; } .kdtc-reader > header .out { background: none; } .kdtc-reader > header .out svg { width: 26px; }
.kdtc-reader .box * { user-select: none !important; -webkit-user-select: none !important; }
.kdtc-reader .whose { position: absolute; inset: 0; z-index: 2; pointer-events: none; } .kdtc-reader > header { position: relative; z-index: 3; }
.kdtc-reader .cover { display: none; position: absolute; inset: 0; z-index: 4; border: 0; background: var(--k-teal); color: var(--k-cream); font: inherit; padding: 2rem; } .kdtc-reader .cover b { font-size: 1.5rem; } .kdtc-reader .cover span { max-width: 26rem; } .kdtc-reader.covered .cover { display: grid; place-content: center; justify-items: center; gap: .6rem; } .kdtc-reader.covered .area { visibility: hidden; }
.kdtc-reader .name { flex: 1; min-width: 0; line-height: 1.2; } .kdtc-reader .name b { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .kdtc-reader .name small { color: #c4d5cf; }
.kdtc-reader .area { flex: 1; min-height: 0; overflow: auto; overscroll-behavior: contain; outline-offset: -3px; padding-bottom: env(safe-area-inset-bottom); }
.kdtc-reader .note { color: var(--k-cream); display: grid; justify-items: center; gap: 1rem; padding: 22vh 1.5rem 0; margin: 0 auto; max-width: 34rem; text-align: center; font-size: 1.1rem; }
.kdtc-reader .box { max-width: 900px; margin: 0 auto; } .kdtc-reader .box:has(.sheet) { max-width: none; } .kdtc-reader .box:has(.sheet) .sheet { max-width: calc(900px * var(--grow, 1)); }
.kdtc-reader .sheet { background: #fff; margin: 0 auto 10px; } .kdtc-reader .sheet canvas { display: block; width: 100%; height: 100%; pointer-events: none; }
.kdtc-reader .slides { max-width: 1100px; } .kdtc-reader .slides img { pointer-events: none; }
.kdtc-reader .word { max-width: none; } .kdtc-reader .kdtc-docx-wrapper { background: none; padding: 14px 0; zoom: var(--zoom, 1); min-width: max-content; } .kdtc-reader .kdtc-docx-wrapper > section.kdtc-docx { box-shadow: none; margin-bottom: 14px; }
.kdtc-reader .flow .kdtc-docx-wrapper { padding: 0; min-width: 0; } .kdtc-reader .flow .kdtc-docx-wrapper > section.kdtc-docx { padding: 1.1rem 1rem !important; margin: 0 0 8px; width: 100%; overflow-x: auto; } .kdtc-reader .flow img { max-width: 100%; height: auto; } .kdtc-reader .flow article { min-width: 0; }
.kdtc-reader .tables, .kdtc-reader .plain { background: #fff; padding: 1rem; } .kdtc-reader .tables { max-width: 1200px; min-height: 100%; } .kdtc-reader .tables h3 { font-size: 1.2rem; margin: .4rem 0 .6rem; color: #1b2426; } .kdtc-reader .wide { overflow-x: auto; margin-bottom: 1.4rem; zoom: var(--zoom, 1); } .kdtc-reader:not(.own) td { border: 1px solid #d5dcda; } .kdtc-reader td { padding: .35rem .55rem; vertical-align: top; min-width: 3rem; max-width: 26rem; overflow-wrap: anywhere; } .kdtc-reader .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
.kdtc-reader .plain { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.6; zoom: var(--zoom, 1); min-height: 90vh; }
</style>

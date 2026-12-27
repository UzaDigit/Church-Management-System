<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { t } from '../i18n';
/** Draw a signature with a finger, a pen or the mouse. value() gives a trimmed PNG with a clear background, or null when nothing was drawn. */
const canvas = ref(null); const drawn = ref(false);
let strokes = []; let now = null; let g; let ratio = 1; let watcher;
const INK = '#12313b';
const dot = (p) => { g.beginPath(); g.arc(p.x, p.y, p.w / 2, 0, 7); g.fill(); };
// Between the middles of the points, so that the line is round and not broken.
const piece = (s, i) => { const [a, b, c] = [s[Math.max(0, i - 2)], s[i - 1], s[i]]; g.lineWidth = c.w; g.beginPath(); g.moveTo((a.x + b.x) / 2, (a.y + b.y) / 2); g.quadraticCurveTo(b.x, b.y, (b.x + c.x) / 2, (b.y + c.y) / 2); g.stroke(); };
const paint = () => { g.setTransform(ratio, 0, 0, ratio, 0, 0); g.clearRect(0, 0, canvas.value.width, canvas.value.height); g.strokeStyle = g.fillStyle = INK; g.lineCap = g.lineJoin = 'round'; for (const s of strokes) { dot(s[0]); for (let i = 1; i < s.length; i++) piece(s, i); } };
const fit = () => { const r = canvas.value.getBoundingClientRect(); if (!r.width) return; ratio = Math.max(2, window.devicePixelRatio || 1); canvas.value.width = Math.round(r.width * ratio); canvas.value.height = Math.round(r.height * ratio); paint(); };
const at = (e, last) => { const r = canvas.value.getBoundingClientRect(); const p = { x: e.clientX - r.left, y: e.clientY - r.top }; const speed = last ? Math.hypot(p.x - last.x, p.y - last.y) : 0;
    // A pen tells how hard it presses; for a finger or a mouse, a quick stroke is thinner.
    const want = e.pointerType === 'pen' && e.pressure ? 1.2 + e.pressure * 3.4 : Math.max(1.6, 3.4 - speed * 0.09); p.w = last ? last.w * 0.65 + want * 0.35 : want; return p; };
const down = (e) => { if (now || e.button > 0) return; e.preventDefault(); canvas.value.setPointerCapture?.(e.pointerId); now = { id: e.pointerId, points: [at(e)] }; strokes.push(now.points); drawn.value = true; dot(now.points[0]); };
const move = (e) => { if (now?.id !== e.pointerId) return; e.preventDefault(); for (const x of e.getCoalescedEvents?.().length ? e.getCoalescedEvents() : [e]) { now.points.push(at(x, now.points.at(-1))); piece(now.points, now.points.length - 1); } };
const up = (e) => { if (now?.id === e.pointerId) now = null; };
const undo = () => { strokes.pop(); drawn.value = strokes.length > 0; paint(); }; const clear = () => { strokes = []; drawn.value = false; paint(); };
const value = () => {
    const all = strokes.flat(); if (all.length < 8) return null;
    const m = 8; const [x0, y0] = [Math.min(...all.map((p) => p.x)) - m, Math.min(...all.map((p) => p.y)) - m]; const [w, h] = [Math.max(...all.map((p) => p.x)) + m - x0, Math.max(...all.map((p) => p.y)) + m - y0];
    if (w < 40) return null;
    const k = Math.min(3, 900 / w); const c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
    const keep = [g, ratio]; g = c.getContext('2d'); g.setTransform(k, 0, 0, k, -x0 * k, -y0 * k); g.strokeStyle = g.fillStyle = INK; g.lineCap = g.lineJoin = 'round'; for (const s of strokes) { dot(s[0]); for (let i = 1; i < s.length; i++) piece(s, i); } [g, ratio] = keep;
    return c.toDataURL('image/png');
};
onMounted(() => { g = canvas.value.getContext('2d'); fit(); watcher = new ResizeObserver(fit); watcher.observe(canvas.value); }); onBeforeUnmount(() => watcher?.disconnect());
defineExpose({ value, clear });
</script>

<template>
    <div><div class="pad"><canvas ref="canvas" role="img" :aria-label="t('Box for your signature', 'Kisanduku cha saini yako')" @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up"></canvas><span v-if="!drawn">{{ t('Sign here with your finger, pen or mouse', 'Saini hapa kwa kidole, kalamu au kipanya') }}</span><i aria-hidden="true"></i></div>
        <div class="d-flex gap-2 mt-2"><button type="button" class="btn btn-sm btn-outline-primary" :disabled="!drawn" @click="undo">{{ t('Undo last stroke', 'Futa mchoro wa mwisho') }}</button><button type="button" class="btn btn-sm btn-outline-primary" :disabled="!drawn" @click="clear">{{ t('Start again', 'Anza upya') }}</button></div></div>
</template>

<style scoped>
.pad { position: relative; height: clamp(190px, 34vh, 260px); max-width: 640px; background: #fff; border: 2px solid #1f6b61; border-radius: .7rem; overflow: hidden; } canvas { position: absolute; inset: 0; width: 100%; height: 100%; touch-action: none; cursor: crosshair; } span { position: absolute; inset: 0; display: grid; place-items: center; padding: 1rem; text-align: center; color: #4b656c; pointer-events: none; } i { position: absolute; left: 8%; right: 8%; bottom: 24%; border-bottom: 1px dashed #a9b8b2; pointer-events: none; }
</style>

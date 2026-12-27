<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { t } from '../i18n';
/** The person drags and enlarges a picture inside the frame that will be seen. Opened by crop() in picture.js. */
const props = defineProps({ job: Object });
const j = props.job;
// Inside an open window, so that the window does not take the focus back.
const home = document.querySelector('.modal.show') ?? document.body;
const frame = (() => { const w = Math.min(innerWidth - 32, 420, ((innerHeight - 260) * j.width) / j.height); return { w, h: (w * j.height) / j.width }; })();
const least = Math.max(frame.w / j.image.naturalWidth, frame.h / j.image.naturalHeight);
const v = reactive({ zoom: 1, x: 0, y: 0 });
const size = computed(() => ({ w: j.image.naturalWidth * least * v.zoom, h: j.image.naturalHeight * least * v.zoom }));
const hold = () => { v.x = Math.min(0, Math.max(frame.w - size.value.w, v.x)); v.y = Math.min(0, Math.max(frame.h - size.value.h, v.y)); };
v.x = (frame.w - size.value.w) / 2; v.y = (frame.h - size.value.h) / 3; hold();
/** Enlarges around one point of the frame, the middle if none is given. */
const enlarge = (to, px = frame.w / 2, py = frame.h / 2) => { const z = Math.min(5, Math.max(1, to)); const k = z / v.zoom; v.x = px - (px - v.x) * k; v.y = py - (py - v.y) * k; v.zoom = z; hold(); };
const fingers = new Map(); const box = ref(null);
const middle = () => { const p = [...fingers.values()]; return { x: (p[0].x + p[1].x) / 2, y: (p[0].y + p[1].y) / 2, d: Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y) || 1 }; };
const down = (e) => { box.value.setPointerCapture?.(e.pointerId); fingers.set(e.pointerId, { x: e.clientX, y: e.clientY }); };
const move = (e) => {
    const last = fingers.get(e.pointerId); if (!last) return;
    const before = fingers.size === 2 ? middle() : null;
    fingers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (!before) { v.x += e.clientX - last.x; v.y += e.clientY - last.y; return hold(); }
    const after = middle(); const r = box.value.getBoundingClientRect();
    v.x += after.x - before.x; v.y += after.y - before.y; enlarge((v.zoom * after.d) / before.d, after.x - r.left, after.y - r.top);
};
const up = (e) => fingers.delete(e.pointerId);
const wheel = (e) => { const r = box.value.getBoundingClientRect(); enlarge(v.zoom * (e.deltaY < 0 ? 1.1 : 0.9), e.clientX - r.left, e.clientY - r.top); };
const keys = (e) => { const step = { ArrowLeft: [-10, 0], ArrowRight: [10, 0], ArrowUp: [0, -10], ArrowDown: [0, 10] }[e.key]; if (step) { e.preventDefault(); v.x += step[0]; v.y += step[1]; hold(); } };
const done = () => {
    const k = j.width / frame.w; const canvas = Object.assign(document.createElement('canvas'), { width: j.width, height: j.height }); const c = canvas.getContext('2d');
    c.fillStyle = '#fff'; c.fillRect(0, 0, j.width, j.height); c.imageSmoothingQuality = 'high'; c.drawImage(j.image, v.x * k, v.y * k, size.value.w * k, size.value.h * k);
    j.resolve(canvas.toDataURL('image/jpeg', 0.82));
};
onMounted(() => box.value.focus());
</script>

<template>
    <Teleport :to="home"><div class="crop" role="dialog" aria-modal="true" :aria-label="t('Position the picture', 'Panga picha')" @keydown.esc.stop.prevent="j.resolve(null)">
        <p>{{ t('Drag the picture to the place you want. Only what is in the frame will be seen.', 'Buruta picha hadi mahali unapotaka. Kitakachoonekana ni kilicho ndani ya fremu tu.') }}</p>
        <div ref="box" class="frame" :class="{ round: j.round }" tabindex="0" :style="{ width: frame.w + 'px', height: frame.h + 'px' }" @pointerdown.prevent="down" @pointermove="move" @pointerup="up" @pointercancel="up" @wheel.prevent="wheel" @keydown="keys"><img :src="j.image.src" alt="" draggable="false" :style="{ width: size.w + 'px', height: size.h + 'px', transform: `translate(${v.x}px, ${v.y}px)` }"></div>
        <label class="zoom"><span>{{ t('Size', 'Ukubwa') }}</span><input type="range" class="form-range" min="1" max="5" step="0.01" :value="v.zoom" @input="enlarge(Number($event.target.value))"></label>
        <div class="d-flex gap-2"><button type="button" class="btn btn-gold" @click="done">{{ t('Use this picture', 'Tumia picha hii') }}</button><button type="button" class="btn btn-outline-light" @click="j.resolve(null)">{{ t('Cancel', 'Ghairi') }}</button></div>
    </div></Teleport>
</template>

<style scoped>
.crop { position: fixed; inset: 0; z-index: 3000; background: var(--k-deep); color: var(--k-cream); display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1rem; padding: 1rem; overscroll-behavior: contain; } p { margin: 0; max-width: 420px; text-align: center; }
.frame { position: relative; overflow: hidden; flex: none; border-radius: .7rem; outline: 3px solid var(--k-gold); outline-offset: 3px; touch-action: none; cursor: grab; user-select: none; } .frame:active { cursor: grabbing; } .round { border-radius: 50%; } img { position: absolute; left: 0; top: 0; max-width: none; transform-origin: 0 0; pointer-events: none; }
.zoom { width: min(100%, 420px); display: flex; align-items: center; gap: 1rem; font-weight: 700; } .zoom input { flex: 1; }
</style>

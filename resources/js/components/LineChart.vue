<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { short } from '../charts';
import { t } from '../i18n';
import { openSource } from '../source';
/**
 * Movement over time. series: [{ name, color, values, dash, src: (i) => source.js }]; labels and titles: one for each point. null = nothing recorded, and the line breaks there.
 * Point, touch or use the arrow keys to read the figures; the same numbers are in the table.
 */
const props = defineProps({ series: Array, labels: Array, titles: Array, unit: { type: String, default: '' }, area: Boolean });
const box = ref(null); const wide = ref(600); const on = ref(null); const table = ref(false);
let watcher; onMounted(() => { watcher = new ResizeObserver(([e]) => { if (e.contentRect.width) wide.value = e.contentRect.width; }); watcher.observe(box.value); }); onBeforeUnmount(() => watcher?.disconnect());
const H = 250; const L = 46; const R = 14; const T = 12; const B = 30;
const all = computed(() => props.series.flatMap((s) => s.values).filter((v) => v !== null));
const nice = (m) => { const p = 10 ** Math.floor(Math.log10(m)); return [1, 1.5, 2, 3, 4, 5, 6, 8, 10].map((k) => k * p).find((v) => v >= m && (v >= 100 || Number.isInteger(v / 2))) ?? 10 * p; };
const top = computed(() => nice(Math.max(2, ...all.value))); const low = computed(() => { const m = Math.min(0, ...all.value); return m < 0 ? -nice(-m) : 0; });
const X = (i) => (props.labels.length < 2 ? (L + wide.value - R) / 2 : L + (i / (props.labels.length - 1)) * (wide.value - L - R));
const Y = (v) => T + (1 - (v - low.value) / (top.value - low.value)) * (H - T - B);
const path = (values) => { let up = true; return values.map((v, i) => { if (v === null) { up = true; return ''; } const c = `${up ? 'M' : 'L'}${X(i).toFixed(1)} ${Y(v).toFixed(1)}`; up = false; return c; }).join(''); };
const shade = computed(() => { const v = props.series[0].values; return props.area && !v.includes(null) && v.length > 1 ? `${path(v)}L${X(v.length - 1)} ${Y(0)}L${X(0)} ${Y(0)}Z` : ''; });
const lone = (values, i) => values[i] !== null && (values[i - 1] ?? null) === null && (values[i + 1] ?? null) === null;
const ticks = computed(() => (low.value < 0 ? [low.value, 0, top.value] : [0, top.value / 2, top.value]));
const every = computed(() => Math.ceil(props.labels.length / Math.max(2, Math.floor((wide.value - L) / 62))));
const near = (e) => { const r = box.value.getBoundingClientRect(); const x = e.clientX - r.left; const n = props.labels.length; on.value = Math.max(0, Math.min(n - 1, n < 2 ? 0 : Math.round(((x - L) / (wide.value - L - R)) * (n - 1)))); };
const key = (e) => { const n = props.labels.length; if (e.key === 'ArrowRight') on.value = Math.min(n - 1, (on.value ?? -1) + 1); else if (e.key === 'ArrowLeft') on.value = Math.max(0, (on.value ?? n) - 1); else if (e.key === 'Escape') on.value = pin.value = null; else if (e.key === 'Enter') pin.value = on.value; else return; e.preventDefault(); };
const full = (v) => (v === null ? t('not recorded', 'haijarekodiwa') : props.unit + v.toLocaleString('en-US'));
// A press keeps the point, and offers the records behind each line.
const pin = ref(null); watch(() => props.series, () => { pin.value = null; }); const any = computed(() => props.series.some((s) => props.labels.some((_, i) => s.values[i] && s.src?.(i))));
const picks = computed(() => (pin.value === null ? [] : props.series.filter((s) => s.values[pin.value] && s.src?.(pin.value)).map((s) => ({ name: s.name, value: full(s.values[pin.value]), src: s.src(pin.value) }))));
const has = computed(() => all.value.some((v) => v));
</script>

<template>
    <div>
        <div v-if="has" class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 small"><span class="d-flex flex-wrap gap-3"><span v-for="s in series" :key="s.name" class="d-inline-flex align-items-center gap-2"><svg width="22" height="8" aria-hidden="true"><line x1="0" y1="4" x2="22" y2="4" :style="{ stroke: s.color }" :stroke-width="s.dash ? 2 : 3" :stroke-dasharray="s.dash ? '4 3' : null" /></svg>{{ s.name }}</span></span>
            <button type="button" class="btn btn-link btn-sm p-0 d-print-none" @click="table = !table">{{ table ? t('Show chart', 'Onyesha chati') : t('Show numbers', 'Onyesha namba') }}</button></div>
        <div v-if="table && has" class="scroll"><table class="table table-sm mb-0"><thead><tr><th></th><th v-for="s in series" :key="s.name" class="text-end">{{ s.name }}</th></tr></thead><tbody><tr v-for="(l, i) in titles" :key="i"><td>{{ l }}</td><td v-for="s in series" :key="s.name" class="text-end num">{{ s.values[i] === null ? '–' : s.values[i].toLocaleString('en-US') }}</td></tr></tbody></table></div>
        <div v-show="!table || !has" ref="box" class="box" :class="{ bare: !has }" :tabindex="has ? 0 : -1" role="img" :aria-label="series.map((s) => s.name).join(', ')" @pointermove="near" @pointerdown="near" @click="near($event); pin = on" @pointerleave="on = null" @blur="on = null" @keydown="key">
            <p v-if="!has" class="none">{{ t('No figures for this period yet.', 'Bado hakuna takwimu za kipindi hiki.') }}</p>
            <svg v-else :width="wide" :height="H"><g v-for="v in ticks" :key="v"><line :x1="L" :x2="wide - R" :y1="Y(v)" :y2="Y(v)" :style="{ stroke: v === 0 ? 'var(--g-grey)' : 'var(--c-line)' }" /><text :x="L - 8" :y="Y(v) + 4" text-anchor="end">{{ v < 0 ? '-' + short(-v) : short(v) }}</text></g>
                <template v-for="(l, i) in labels" :key="i"><text v-if="i % every === 0" :x="X(i)" :y="H - 8" :text-anchor="i === 0 && labels.length > 1 ? 'start' : 'middle'">{{ l }}</text></template>
                <path v-if="shade" :d="shade" :style="{ fill: series[0].color }" opacity=".12" /><line v-if="pin !== null && picks.length" :x1="X(pin)" :x2="X(pin)" :y1="T" :y2="H - B" style="stroke: var(--k-gold)" stroke-width="2" /><line v-if="on !== null" :x1="X(on)" :x2="X(on)" :y1="T" :y2="H - B" style="stroke: var(--g-grey)" />
                <g v-for="s in [...series].reverse()" :key="s.name"><path :d="path(s.values)" fill="none" :style="{ stroke: s.color }" :stroke-width="s.dash ? 1.8 : 2.5" :stroke-dasharray="s.dash ? '5 4' : null" stroke-linejoin="round" stroke-linecap="round" /><template v-for="(v, i) in s.values" :key="i"><circle v-if="v !== null && (on === i || lone(s.values, i))" :cx="X(i)" :cy="Y(v)" r="4.5" :style="{ fill: s.color, stroke: 'var(--c-card)' }" stroke-width="2" /></template></g></svg>
            <div v-if="has && on !== null" class="tip" :style="X(on) < wide / 2 ? { left: X(on) + 12 + 'px' } : { right: wide - X(on) + 12 + 'px' }"><b>{{ titles[on] }}</b><div v-for="s in series" :key="s.name"><i :style="{ background: s.color }"></i>{{ s.name }} <span class="num fw-bold">{{ full(s.values[on]) }}</span></div></div></div>
        <div v-if="has && picks.length" class="picks d-print-none"><b>{{ titles[pin] }}</b><button v-for="p in picks" :key="p.name" type="button" class="btn btn-sm btn-outline-primary" @click="openSource(p.src, `${p.name}, ${titles[pin]}`)">{{ p.name }}: {{ p.value }} ›</button></div><p v-else-if="has && any" class="picks-hint d-print-none">{{ t('Press a point to see where the figure comes from.', 'Bonyeza sehemu ya chati uone takwimu imetoka wapi.') }}</p>
    </div>
</template>

<style scoped>
.box { position: relative; min-height: 80px; touch-action: pan-y; border-radius: .4rem; } .box:focus-visible { outline: 3px solid #e9b44c; outline-offset: 3px; } svg { display: block; } text { font-size: 13px; fill: var(--t-dim); } .bare { min-height: 0; } .none { padding: 0; margin: 0; color: var(--t-dim); } .scroll { max-height: 280px; overflow: auto; }
.tip { position: absolute; top: 6px; z-index: 3; pointer-events: none; max-width: 78%; background: var(--c-raise); border: 1px solid var(--bs-border-color); border-radius: 8px; padding: 7px 11px; font-size: .9rem; box-shadow: 0 4px 14px #142e3626; } .tip i { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; }
.picks { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .6rem; } .picks-hint { margin: .3rem 0 0; font-size: .9rem; color: var(--t-dim); }
</style>

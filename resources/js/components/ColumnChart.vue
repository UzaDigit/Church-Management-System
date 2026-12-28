<script setup>
import { computed, ref, watch } from 'vue';
import { short } from '../charts';
import { t } from '../i18n';
import { openSource } from '../source';
// rows: [{ label, title, values: [..] }], series: [{ name, color, src: (i) => source.js }]
const props = defineProps({ rows: Array, series: Array, unit: { type: String, default: 'TZS ' } });
const on = ref(null);
const table = ref(false);
const max = computed(() => Math.max(0, ...props.rows.flatMap((r) => r.values)));
const top = computed(() => { const m = max.value || 1; const p = 10 ** Math.floor(Math.log10(m)); return [1, 1.5, 2, 3, 4, 5, 8, 10].map((k) => k * p).find((v) => v >= m && (v >= 100 || Number.isInteger(v / 2))) ?? 10 * p; });
const every = computed(() => Math.ceil(props.rows.length / 8));
const pin = ref(null); watch(() => props.rows, () => { pin.value = null; }); const has = computed(() => max.value > 0); const any = computed(() => props.series.some((s, k) => props.rows.some((r, i) => r.values[k] && s.src?.(i))));
const picks = computed(() => (pin.value === null ? [] : props.series.map((s, k) => ({ name: s.name, value: full(props.rows[pin.value].values[k]), n: props.rows[pin.value].values[k], src: s.src?.(pin.value) })).filter((p) => p.n && p.src)));
const full = (v) => props.unit + v.toLocaleString('en-US');
</script>

<template>
    <div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 small">
            <span v-if="series.length > 1" class="d-flex gap-3"><span v-for="s in series" :key="s.name"><i class="key" :style="{ background: s.color }"></i>{{ s.name }}</span></span><span v-else>{{ series[0].name }}</span>
            <button type="button" class="btn btn-link btn-sm p-0 d-print-none" @click="table = !table">{{ table ? t('Show chart', 'Onyesha chati') : t('Show numbers', 'Onyesha namba') }}</button>
        </div>
        <p v-if="!max" class="text-secondary mb-0">{{ t('No figures for this period yet.', 'Bado hakuna takwimu za kipindi hiki.') }}</p>
        <table v-else-if="table" class="table table-sm mb-0"><thead><tr><th></th><th v-for="s in series" :key="s.name" class="text-end">{{ s.name }}</th></tr></thead><tbody><tr v-for="(r, i) in rows" :key="i"><td>{{ r.title }}</td><td v-for="(v, k) in r.values" :key="k" class="text-end num">{{ v.toLocaleString('en-US') }}</td></tr></tbody></table>
        <div v-else class="plot" @mouseleave="on = null">
            <div class="axis"><span v-for="f in [1, 0.5, 0]" :key="f">{{ short(top * f) }}</span></div>
            <div class="area">
                <u v-for="f in [0, 0.5, 1]" :key="f" :style="{ bottom: f * 100 + '%' }"></u>
                <button v-for="(r, i) in rows" :key="i" type="button" class="col-g" :aria-label="r.title + ': ' + series.map((s, k) => s.name + ' ' + full(r.values[k])).join(', ')" @mouseenter="on = i" @focus="on = i" @blur="on = null" @click="on = pin = i">
                    <b v-for="(v, k) in r.values" :key="k" :style="{ height: (v / top) * 100 + '%', background: series[k].color, opacity: on === null || on === i ? 1 : 0.45 }"></b>
                    <span v-if="i % every === 0" class="lab">{{ r.label }}</span>
                </button>
                <div v-if="on !== null && rows[on]" class="tip" :style="on < rows.length / 2 ? { left: ((on + 1) / rows.length) * 100 + '%' } : { right: (1 - on / rows.length) * 100 + '%' }"><b>{{ rows[on].title }}</b><div v-for="(s, k) in series" :key="s.name"><i class="key" :style="{ background: s.color }"></i>{{ s.name }} <span class="num">{{ full(rows[on].values[k]) }}</span></div></div>
            </div>
        </div>
        <div v-if="has && picks.length" class="picks d-print-none"><b>{{ rows[pin].title }}</b><button v-for="p in picks" :key="p.name" type="button" class="btn btn-sm btn-outline-primary" @click="openSource(p.src, `${p.name}, ${rows[pin].title}`)">{{ p.name }}: {{ p.value }} ›</button></div><p v-else-if="has && any" class="picks-hint d-print-none">{{ t('Press a point to see where the figure comes from.', 'Bonyeza sehemu ya chati uone takwimu imetoka wapi.') }}</p>
    </div>
</template>

<style scoped>
.key { display: inline-block; width: 11px; height: 11px; border-radius: 3px; margin-right: 5px; }
.plot { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 8px; height: 230px; padding: 8px 0 26px; }
.axis { display: flex; flex-direction: column; justify-content: space-between; margin: -9px 0; font-size: .85rem; color: var(--bs-secondary-color); text-align: right; }
.area { position: relative; display: flex; } .area u { position: absolute; inset-inline: 0; border-top: 1px solid var(--c-line); }
.col-g { flex: 1; min-width: 0; position: relative; display: flex; align-items: flex-end; justify-content: center; gap: 2px; padding: 0 2px; border: 0; background: none; height: 100%; }
.col-g b { flex: 0 1 22px; min-width: 2px; border-radius: 4px 4px 0 0; } .lab { position: absolute; top: calc(100% + 4px); left: 50%; transform: translateX(-50%); font-size: .82rem; color: var(--bs-secondary-color); white-space: nowrap; }
.tip { position: absolute; top: 0; z-index: 3; pointer-events: none; background: var(--c-raise); border: 1px solid var(--bs-border-color); border-radius: 8px; padding: 6px 10px; font-size: .9rem; white-space: nowrap; box-shadow: 0 4px 14px #142e3626; }
.picks { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .6rem; } .picks-hint { margin: .3rem 0 0; font-size: .9rem; color: var(--t-dim); }
</style>

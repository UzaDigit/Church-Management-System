<script setup>
import { t } from '../i18n';
/** Shades from light to dark for low to high. rows: [{ name, note, cells: [number|null] }]; heads: names of the columns; most: what the darkest means. */
const props = defineProps({ rows: Array, heads: Array, most: Number, unit: { type: String, default: '' }, first: String });
const STEPS = [0, 1, 2, 3, 4, 5].map((i) => `var(--h${i})`);
const step = (v) => (v <= 0 ? 0 : Math.min(5, Math.max(1, Math.ceil((v / Math.max(1, props.most)) * 5))));
</script>

<template>
    <div class="wrap" tabindex="0" role="region"><table><thead><tr><th class="left">{{ first }}</th><th v-for="h in heads" :key="h">{{ h }}</th></tr></thead><tbody><tr v-for="r in rows" :key="r.name"><th class="left">{{ r.name }}<small>{{ r.note }}</small></th><td v-for="(h, i) in heads" :key="h" :style="r.cells[i] == null ? {} : { background: STEPS[step(r.cells[i])], color: step(r.cells[i]) > 3 ? 'var(--h-high)' : 'var(--h-low)' }">{{ r.cells[i] == null ? '' : r.cells[i] + unit }}</td></tr></tbody></table></div>
    <div class="scale small">{{ t('Less', 'Kidogo') }}<i v-for="c in STEPS" :key="c" :style="{ background: c }"></i>{{ t('More', 'Zaidi') }}</div>
</template>

<style scoped>
.wrap { overflow-x: auto; margin: 0 -1rem; padding: 0 1rem; } table { width: 100%; border-collapse: separate; border-spacing: 3px; } th, td { padding: .5rem .4rem; text-align: center; font-weight: 700; min-width: 46px; } thead th { font-size: .9rem; color: var(--t-dim); } td { border-radius: 5px; print-color-adjust: exact; -webkit-print-color-adjust: exact; } .left { text-align: left; min-width: 118px; line-height: 1.2; } small { display: block; font-weight: 400; color: var(--t-dim); } .scale { display: flex; align-items: center; gap: 4px; margin-top: .7rem; color: var(--t-dim); } .scale i { width: 22px; height: 12px; border-radius: 3px; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
</style>

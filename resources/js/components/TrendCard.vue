<script setup>
import { computed } from 'vue';
import { t } from '../i18n';
/** One measure: its figure, the change against the period before, and its small line. */
const props = defineProps({ label: String, value: [String, Number], now: Array, total: Number, before: Number, note: String, down: Boolean });
const change = computed(() => { const [a, b] = [props.total, props.before]; if (a === undefined || b === undefined) return null; if (a === b) return { mark: '=', text: t('no change', 'haijabadilika') }; if (!b) return { mark: '▲', up: true, text: t('was 0 before', 'awali ilikuwa 0') }; const p = Math.round(((a - b) / Math.abs(b)) * 100); return { mark: a > b ? '▲' : '▼', up: a > b, text: `${Math.abs(p)}%` }; });
// Good or bad depends on the measure: less spending is not bad news.
const tone = computed(() => (!change.value || change.value.up === undefined || props.down ? 'same' : change.value.up ? 'good' : 'bad'));
const line = computed(() => { const v = (props.now ?? []).map((x) => x ?? 0); if (v.length < 2 || !v.some(Boolean)) return null; const [hi, lo] = [Math.max(...v), Math.min(...v)]; return v.map((x, i) => `${((i / (v.length - 1)) * 116 + 2).toFixed(1)},${(hi === lo ? 17 : 31 - ((x - lo) / (hi - lo)) * 28).toFixed(1)}`).join(' '); });
</script>

<template>
    <div class="trend"><span>{{ label }}</span><b class="num">{{ value }}</b><svg v-if="line" viewBox="0 0 120 34" preserveAspectRatio="none" aria-hidden="true"><polyline :points="line" fill="none" style="stroke: var(--g-in)" stroke-width="2.2" vector-effect="non-scaling-stroke" stroke-linejoin="round" /></svg><div v-else-if="now" class="flat"></div>
        <small v-if="change" :class="tone">{{ change.mark }} {{ change.text }}</small><small v-if="note" class="same">{{ note }}</small></div>
</template>

<style scoped>
.trend { display: flex; flex-direction: column; gap: .15rem; background: var(--c-card); border: 1px solid var(--bs-border-color); border-radius: .75rem; padding: .95rem 1.05rem; min-width: 0; } span { color: var(--t-dim); font-weight: 700; line-height: 1.2; } b { font-size: 1.7rem; font-weight: 900; line-height: 1.15; overflow-wrap: anywhere; } svg { width: 100%; height: 34px; margin: .3rem 0; } .flat { height: 34px; margin: .3rem 0; border-bottom: 2px solid var(--c-line); } small { font-size: .92rem; font-weight: 700; } .good { color: var(--t-good); } .bad { color: var(--t-bad); } .same { color: var(--t-dim); font-weight: 500; }
@media (max-width: 575px) { .trend { padding: .8rem .8rem; } .trend b { font-size: 1.35rem; } } 
</style>

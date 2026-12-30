<script setup>
import { computed } from 'vue';
import { t } from '../i18n';
import { signed } from '../charts';
import { src } from '../source';
import SeeNumber from './SeeNumber.vue';
/** One accounting statement. rows come from App\Services\Accounting: { kind: head | line | total | mark, sw, en, now, before, src } */
const props = defineProps({ rows: Array, columns: Array, spans: Array });
const two = computed(() => props.columns.length > 1);
const of = (r, i) => (r.src && props.spans?.[i] ? src(r.src[0], r.src[1], ...props.spans[i]) : null);
</script>

<template>
    <table class="books"><thead><tr><th>TZS</th><th v-for="c in columns" :key="c">{{ c }}</th></tr></thead>
        <tbody><tr v-for="(r, i) in rows" :key="i" :class="r.kind"><th v-if="r.kind === 'head'" :colspan="columns.length + 1">{{ t(r.en, r.sw) }}</th><template v-else><td>{{ t(r.en, r.sw) }}</td><td class="num"><SeeNumber :value="signed(r.now)" :src="r.now ? of(r, 0) : null" :title="t(r.en, r.sw)" /></td><td v-if="two" class="num old"><SeeNumber v-if="r.before !== null" :value="signed(r.before)" :src="r.before ? of(r, 1) : null" :title="t(r.en, r.sw)" /></td></template></tr></tbody></table>
</template>

<style scoped>
.books { width: 100%; border-collapse: collapse; line-height: 1.3; } th, td { padding: .55rem .5rem; vertical-align: top; overflow-wrap: anywhere; } th:first-child, td:first-child { text-align: left; } thead th { background: var(--k-teal); color: var(--k-cream); text-align: right; font-weight: 700; } .num { text-align: right; white-space: nowrap; } .old { color: var(--t-dim); }
tbody tr { border-bottom: 1px solid var(--c-line); } .head th { padding-top: 1.2rem; font-size: 1.1rem; font-weight: 800; color: var(--t-act); border-bottom: 2px solid var(--t-act); } .line td:first-child { padding-left: 1rem; } .total td { font-weight: 800; border-top: 2px solid var(--t-act); } .mark td { font-weight: 900; font-size: 1.1rem; background: var(--c-note); border-top: 2px solid var(--k-gold); border-bottom: 4px double var(--k-gold); }
@media (max-width: 575px) { .books { font-size: .95rem; } th, td { padding: .5rem .3rem; } .line td:first-child { padding-left: .5rem; } } @media print { th, td { padding: .28rem .4rem; } .head th { padding-top: .7rem; } thead th, .mark td { print-color-adjust: exact; -webkit-print-color-adjust: exact; } tr { break-inside: avoid; } }
@media print { td, th { padding-top: .17rem !important; padding-bottom: .17rem !important; } }
</style>

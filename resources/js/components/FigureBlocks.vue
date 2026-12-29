<script setup>
import KpiBox from './KpiBox.vue';
import { locale, t } from '../i18n';
import { src } from '../source';
/** Blocks of App\Services\Together: each brings its own title, figures, table and note in both languages. The same blocks go into the Word and Excel files. */
defineProps({ blocks: Array, from: String, to: String });
const say = (x) => (Array.isArray(x) ? t(x[0], x[1]) : typeof x === 'number' ? x.toLocaleString(locale.lang === 'sw' ? 'en-US' : 'en-US') : x);
const isText = (rows, i) => rows.every((r) => typeof r[i] !== 'number');
</script>

<template>
    <div class="blocks"><section v-for="b in blocks" :key="b.key"><h4>{{ say(b.title) }}</h4><p v-if="b.note" class="mb-3">{{ say(b.note) }}</p>
        <div v-if="b.cards.length" class="kpis"><KpiBox v-for="c in b.cards" :key="c[0]" :value="say(c[2])" :label="t(c[0], c[1])" :src="c[3] && c[2] ? src(c[3][0], c[3][1], from, to) : null" /></div>
        <div v-if="b.rows.length" class="table-responsive mt-3"><table class="table mb-0"><thead><tr><th v-for="(h, i) in b.head" :key="i" :class="{ 'text-end': !isText(b.rows, i) }">{{ say(h) }}</th></tr></thead><tbody><tr v-for="(r, k) in b.rows" :key="k"><td v-for="(x, i) in r" :key="i" :class="{ 'text-end num': !isText(b.rows, i) }">{{ say(x) }}</td></tr></tbody></table></div></section></div>
</template>

<style scoped>
.blocks { display: grid; gap: 1.9rem; grid-template-columns: minmax(0, 1fr); } h4 { font-size: 1.2rem; margin-bottom: .6rem; } .table { --bs-table-bg: transparent; } th { font-size: .95rem; vertical-align: bottom; } tr { break-inside: avoid; }
</style>

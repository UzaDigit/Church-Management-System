<script setup>
import { computed, ref } from 'vue';
import { t } from '../i18n';
import { openSource } from '../source';
/** columns: [{ key, label, text (left aligned), show: (row) => words, bar: (row) => 0..1, tone: (row) => 'good'|'bad', src: (row) => source.js }]. Press a heading to sort. */
const props = defineProps({ rows: Array, columns: Array, empty: String });
const by = ref(null); const down = ref(true);
const sort = (c) => { if (by.value === c.key) down.value = !down.value; else { by.value = c.key; down.value = !c.text; } };
const list = computed(() => (!by.value ? props.rows : [...props.rows].sort((a, b) => { const [x, y] = [a[by.value], b[by.value]]; const n = typeof x === 'string' || typeof y === 'string' ? String(x ?? '').localeCompare(String(y ?? '')) : (x ?? -Infinity) - (y ?? -Infinity); return down.value ? -n : n; })));
const words = (c, r) => (c.show ? c.show(r) : r[c.key] ?? '–');
</script>

<template>
    <p v-if="!rows.length" class="text-secondary mb-0">{{ empty ?? t('Nothing recorded yet.', 'Bado hakuna rekodi.') }}</p>
    <div v-else class="wrap" tabindex="0" role="region"><table><thead><tr><th v-for="c in columns" :key="c.key" :class="{ left: c.text }" :aria-sort="by === c.key ? (down ? 'descending' : 'ascending') : 'none'"><button type="button" @click="sort(c)">{{ c.label }}<i>{{ by === c.key ? (down ? '▼' : '▲') : '' }}</i></button></th></tr></thead>
        <tbody><tr v-for="(r, i) in list" :key="i"><td v-for="c in columns" :key="c.key" :class="[{ left: c.text, num: !c.text }, c.tone?.(r)]"><button v-if="r[c.key] !== 0 && c.src?.(r)" type="button" class="cell" @click="openSource(c.src(r), c === columns[0] ? words(c, r) : `${words(columns[0], r)}: ${c.label}`)">{{ words(c, r) }}</button><template v-else>{{ words(c, r) }}</template><u v-if="c.bar"><i :style="{ width: Math.max(0, Math.min(1, c.bar(r))) * 100 + '%' }"></i></u></td></tr></tbody></table></div>
</template>

<style scoped>
.cell { position: relative; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: inherit; text-decoration: underline; text-decoration-color: var(--t-act); text-decoration-thickness: 2px; text-underline-offset: 4px; } .cell::after { content: ''; position: absolute; inset: -.6rem -.7rem; } .cell:hover { color: var(--t-act); } @media print { .cell { text-decoration: none; } }
.wrap { overflow-x: auto; margin: 0 -1rem; padding: 0 1rem; } table { width: 100%; border-collapse: collapse; } th, td { padding: .6rem .7rem; text-align: right; white-space: nowrap; border-bottom: 1px solid var(--bs-border-color); } th { background: var(--k-teal); color: var(--k-cream); padding: 0; } th button { width: 100%; min-height: 44px; padding: .5rem .7rem; border: 0; background: none; color: inherit; font-weight: 700; text-align: inherit; } th i { font-style: normal; font-size: .75rem; margin-left: .3rem; } .left { text-align: left; } td.left { white-space: normal; min-width: 130px; font-weight: 700; } tbody tr:hover { background: var(--c-soft); }
u { display: block; height: 6px; margin-top: 5px; border-radius: 3px; background: var(--c-track); text-decoration: none; overflow: hidden; } u i { display: block; height: 100%; background: var(--g-in); border-radius: 3px; } .good { color: var(--t-good); font-weight: 700; } .bad { color: var(--t-bad); font-weight: 700; }
@media print { .wrap { overflow: visible; margin: 0; padding: 0; } th button, td { padding: .3rem .35rem; font-size: .82rem; white-space: normal; } td.left { min-width: 84px; } th { print-color-adjust: exact; -webkit-print-color-adjust: exact; } }
</style>

<script setup>
import { computed } from 'vue';
import { clock, lasts, plus, t } from '../i18n';
/** How the time of one lesson is used, part by part, from the facilitator guide. With a starting time, each part has its hour. */
const props = defineProps({ rows: Array, start: String });
const total = computed(() => props.rows.reduce((n, r) => n + r.min, 0));
const list = computed(() => { let past = 0; return props.rows.map((r) => { const at = props.start && clock(plus(props.start, past)); past += r.min; return { ...r, at }; }); });
</script>

<template>
    <div class="agenda"><h3 class="h6 mb-2">{{ t('Time plan of the lesson', 'Mpango wa muda wa somo') }} <small>({{ lasts(total) }})</small></h3>
        <ol><li v-for="(r, i) in list" :key="i" :class="{ topic: r.min === 15 }"><span v-if="r.at" class="at">{{ r.at }}</span><span>{{ t(r.en, r.sw) }}</span><b>{{ t(`${r.min} min`, `dak ${r.min}`) }}</b></li></ol></div>
</template>

<style scoped>.agenda { border: 1px solid var(--c-line); border-radius: .6rem; padding: .8rem 1rem; } small { color: var(--t-dim); font-weight: 400; } ol { margin: 0; padding: 0; list-style: none; } li { display: flex; align-items: baseline; gap: .8rem; padding: .35rem 0; border-top: 1px solid var(--c-line); line-height: 1.3; } li > span:not(.at) { flex: 1; min-width: 0; } .at { flex: none; width: 8.2em; color: var(--t-dim); font-size: .95em; } .topic > span:not(.at) { font-weight: 700; } b { flex: none; font-variant-numeric: tabular-nums; } @media (max-width: 575px) { li { flex-wrap: wrap; gap: 0 .8rem; } .at { width: 100%; } }</style>

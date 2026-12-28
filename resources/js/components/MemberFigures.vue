<script setup>
import { computed } from 'vue';
import { questions, word } from '../about';
import { t } from '../i18n';
import BarList from './BarList.vue';
/** The members in figures. Counted from the people in the list, so the filters apply here too. */
const props = defineProps({ members: Array, details: Object }); const emit = defineEmits(['filter']);
const KEYS = ['gender', 'age_group', 'marital', 'education', 'work', 'needs', 'free', 'saved', 'saved_ready', 'baptised', 'heard'];
const filled = computed(() => props.members.filter((m) => props.details[m.id]?.gender));
const card = (key) => { const q = questions()[key]; const told = props.members.map((m) => props.details[m.id]?.[key]).filter((v) => (Array.isArray(v) ? v.length : v)); const counts = {}; told.flat().forEach((v) => { counts[v] = (counts[v] ?? 0) + 1; }); let rows = Object.keys(q.options).map((v) => ({ label: word(key, v), value: counts[v] ?? 0, press: () => emit('filter', key, v) })); if (key !== 'age_group' && key !== 'education') rows = rows.sort((a, b) => b.value - a.value); return { key, title: t(q.en, q.sw), told: told.length, rows: rows.map((r) => ({ ...r, note: r.value ? `${Math.round((r.value / told.length) * 100)}%` : '' })) }; };
const cards = computed(() => KEYS.map(card).filter((c) => c.told));
const tally = (of) => { const n = {}; props.members.forEach((m) => { const v = of(m); if (v) n[v] = (n[v] ?? 0) + 1; }); return Object.entries(n).map(([label, value]) => ({ label, value, press: () => emit('filter', 'q', label.split(/[,(]/)[0].trim()) })).sort((a, b) => b.value - a.value).slice(0, 12); };
const places = computed(() => [[t('Region', 'Mkoa'), tally((m) => m.region)], [t('District', 'Wilaya'), tally((m) => props.details[m.id]?.district && `${props.details[m.id].district} (${m.region})`)], [t('Ward', 'Kata'), tally((m) => props.details[m.id]?.ward && `${props.details[m.id].ward}, ${props.details[m.id].district}`)]].filter((p) => p[1].length));
</script>

<template>
    <div class="d-grid gap-3"><p class="mb-0">{{ t(`${filled.length} of ${members.length} people have filled in their details. Percentages are of those who answered.`, `Watu ${filled.length} kati ya ${members.length} wamejaza taarifa zao. Asilimia ni za waliojibu.`) }}</p>
        <div class="row g-3"><div v-for="c in cards" :key="c.key" class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-1">{{ c.title }}</h2><p class="small text-secondary">{{ t(`${c.told} answered`, `Waliojibu ${c.told}`) }}</p><BarList :rows="c.rows" /></div></div></div>
            <div v-for="p in places" :key="p[0]" class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ p[0] }}</h2><BarList :rows="p[1]" /></div></div></div></div></div>
</template>

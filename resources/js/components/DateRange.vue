<script setup>
import { computed } from 'vue';
import { t, today } from '../i18n';
import { custom, inWords, make } from '../dates';
/** The date filter, the same on every page. A list on the phone, buttons on a wide screen; the arrows go one period back or forward. bare: without "All dates". past: not beyond today. */
const props = defineProps({ bare: Boolean, past: Boolean, label: String }); const r = defineModel({ type: Object, required: true });
const KEYS = computed(() => [...(props.bare ? [] : [['all', 0, t('All dates', 'Tarehe zote')]]), ['day', 0, t('Today', 'Leo')], ['week', 0, t('This week', 'Wiki hii')], ['week', -1, t('Last week', 'Wiki iliyopita')], ['month', 0, t('This month', 'Mwezi huu')], ['quarter', 0, t('This quarter', 'Robo hii ya mwaka')], ['half', 0, t('Semi-annual', 'Nusu mwaka')], ['year', 0, t('Yearly', 'Mwaka huu')], ['custom', 0, t('Choose dates', 'Chagua tarehe')]]);
const now = computed(() => KEYS.value.findIndex(([unit, off]) => unit === r.value.unit && off === r.value.off));
const choose = (n) => { const [unit, off] = KEYS.value[n]; if (unit !== 'custom') r.value = make(unit, off, props.past); else { const x = r.value.from ? r.value : make('month', 0, props.past); r.value = custom(x.from, x.to); } };
const move = (n) => { r.value = make(r.value.unit, r.value.off + n, props.past); };
const last = computed(() => props.past && r.value.to >= today());
// The two days always stay in order, and an emptied box changes nothing.
const set = (k, e) => { const v = e.target.value; if (!/^[12]\d{3}-\d\d-\d\d$/.test(v)) { e.target.value = r.value[k]; return; } r.value = custom(k === 'from' ? v : r.value.from > v ? v : r.value.from, k === 'to' ? v : r.value.to < v ? v : r.value.to); };
</script>

<template>
    <div class="dates d-print-none" role="group" :aria-label="label ?? t('Dates', 'Tarehe')"><span v-if="label" class="name">{{ label }}</span>
        <select class="form-select few" :aria-label="label ?? t('Dates', 'Tarehe')" :value="now" @change="choose(Number($event.target.value))"><option v-if="now < 0" :value="-1">{{ inWords(r) }}</option><option v-for="([, , name], n) in KEYS" :key="n" :value="n">{{ name }}</option></select>
        <div class="many"><button v-for="([, , name], n) in KEYS" :key="n" type="button" :aria-pressed="now === n" @click="choose(n)">{{ name }}</button></div>
        <div v-if="r.unit === 'custom'" class="own"><label><span>{{ t('From', 'Kuanzia') }}</span><input type="date" class="form-control" :value="r.from" @change="set('from', $event)"></label><label><span>{{ t('To', 'Hadi') }}</span><input type="date" class="form-control" :value="r.to" :max="past ? today() : null" @change="set('to', $event)"></label></div>
        <div v-else-if="r.from" class="line"><button type="button" :aria-label="t('The one before', 'Kilichotangulia')" @click="move(-1)">‹</button><b aria-live="polite">{{ inWords(r) }}</b><button type="button" :disabled="last" :aria-label="t('The next one', 'Kinachofuata')" @click="move(1)">›</button></div></div>
</template>

<style scoped>
.dates { display: grid; gap: .5rem; grid-template-columns: minmax(0, 1fr); } .name { font-weight: 700; } .many { display: none; }
.line { display: flex; align-items: center; justify-content: space-between; gap: .5rem; min-height: 44px; border-radius: .7rem; background: var(--c-soft); } .line b { text-align: center; line-height: 1.2; } .line button { flex: none; width: 48px; height: 44px; border: 0; background: none; color: var(--t-act); font-size: 1.7rem; line-height: 1; } .line button:disabled { opacity: .3; }
.own { display: grid; grid-template-columns: repeat(auto-fit, minmax(145px, 1fr)); gap: .5rem; } .own label { min-width: 0; } .own span { display: block; font-size: .95rem; margin-bottom: .15rem; }
@media (min-width: 992px) { .few { display: none; } .many { display: flex; flex-wrap: wrap; gap: .4rem; } .many button { min-height: 40px; padding: 0 .9rem; border: 1px solid var(--c-line); border-radius: .6rem; background: var(--c-card); color: inherit; font: inherit; font-weight: 700; } .many [aria-pressed='true'] { background: #1F6B61; border-color: #1F6B61; color: #fff; } .line { justify-self: start; min-width: 330px; } .own { justify-self: start; grid-template-columns: repeat(2, 190px); } }
</style>

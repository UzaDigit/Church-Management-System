<script setup>
import { computed } from 'vue';
import { date, dayName, lasts, later, span, t, today, tr } from '../i18n';
/** When a class is held: the day of the week, the first date, the time and the length. The days of all lessons are worked out here and shown before saving. */
const props = defineProps({ form: Object, item: Object, lengths: Array, topics: Array });
const d = computed(() => props.form.data);
const n = computed(() => Number(d.value.lessons) || 0); const every = computed(() => Number(d.value.every) || 7);
const dayOf = (value) => new Date(`${value}T12:00:00Z`).getUTCDay();
const weekly = computed(() => every.value % 7 === 0);
const chosen = computed(() => (d.value.starts_on ? dayOf(d.value.starts_on) : null));
/** A day of the week moves the first date to the nearest such day from the date chosen, or from today. */
const pick = (day) => { const from = d.value.starts_on || today(); d.value.starts_on = later(from, (day - dayOf(from) + 7) % 7); };
const minutes = computed(() => Number(d.value.minutes) || (props.lengths?.[0] ?? 0));
// The server keeps the day of a lesson that was already taught (ClassWeek::isTaught).
const rows = computed(() => (!d.value.starts_on ? [] : Array.from({ length: Math.min(n.value, 60) }, (_, i) => { const w = props.item?.weeks[i]; const kept = w && (w.ended || w.taught); return { n: i + 1, day: kept ? w.held_on : later(d.value.starts_on, i * every.value), kept, title: w ? tr(w, 'title') : props.topics?.[i] }; })));
const named = (r) => (r.title && !/ \d+$/.test(r.title) ? r.title : '');
const rhythm = computed(() => (weekly.value && chosen.value !== null ? (every.value === 7 ? t(`Every ${dayName(chosen.value)}`, `Kila ${dayName(chosen.value)}`) : t(`${dayName(chosen.value)}, every ${every.value / 7} weeks`, `${dayName(chosen.value)}, kila wiki ${every.value / 7}`)) : t(every.value === 1 ? 'Every day' : `Every ${every.value} days`, every.value === 1 ? 'Kila siku' : `Kila siku ${every.value}`)));
</script>

<template>
    <div class="when"><h3 class="h5 mb-2">{{ t('Day and time', 'Siku na muda') }}</h3>
        <template v-if="weekly"><div id="days" class="form-label">{{ t('Held every', 'Hufanyika kila') }}</div><div class="days" role="group" aria-labelledby="days"><button v-for="x in [1, 2, 3, 4, 5, 6, 0]" :key="x" type="button" :aria-pressed="chosen === x" @click="pick(x)">{{ dayName(x) }}</button></div></template>
        <div class="row g-3 mt-0"><div class="col-sm-6"><FormField name="starts_on" type="date" :form="form" :label="t('Date it begins', 'Tarehe ya kuanza')" :hint="t('Empty: visitors see “dates to be announced”.', 'Ukiacha wazi: wageni wataona “tarehe zitatangazwa”.')" /></div>
            <div class="col-sm-6"><FormField name="start_time" type="time" :form="form" :label="t('Time it begins', 'Muda wa kuanza')" :hint="d.start_time ? span(d.start_time, minutes) : t('Each lesson opens by itself at this time.', 'Kila somo litafunguka lenyewe muda huu.')" :required="!!d.starts_on" /></div>
            <div class="col-12"><FormField v-if="lengths?.length" name="minutes" :form="form" :label="t('Length of each lesson, by the guide', 'Muda wa kila somo, kwa mwongozo')" :options="lengths.map((m, i) => ({ value: m, label: `${i ? t('Short lesson', 'Somo fupi') : t('Full lesson', 'Somo kamili')}: ${lasts(m)}` }))" /><FormField v-else name="minutes" type="number" inputmode="numeric" min="15" max="720" :form="form" :label="t('Length of each lesson, in minutes', 'Muda wa kila somo, kwa dakika')" /></div></div>
        <div v-if="rows.length" class="plan" aria-live="polite"><b class="d-block">{{ rhythm }}<template v-if="d.start_time">, {{ span(d.start_time, minutes) }}</template></b><div class="small mb-2">{{ t(`${rows.length} lessons, ${date(rows[0].day)} to ${date(rows.at(-1).day)}`, `Masomo ${rows.length}, ${date(rows[0].day)} hadi ${date(rows.at(-1).day)}`) }}</div>
            <ol><li v-for="r in rows" :key="r.n"><b>{{ date(r.day) }}</b><span>{{ dayName(dayOf(r.day)) }}<template v-if="named(r)"> · {{ named(r) }}</template><small v-if="r.kept"> ({{ t('already taught, its day stays', 'limeshafundishwa, siku yake inabaki') }})</small></span></li></ol></div></div>
</template>

<style scoped>
.when { padding: 1rem; border: 2px solid var(--k-gold); border-radius: .8rem; } .days { display: grid; grid-template-columns: repeat(auto-fill, minmax(92px, 1fr)); gap: 6px; } .days button { min-height: 44px; padding: 0 .4rem; border: 1px solid var(--c-line); border-radius: .5rem; background: var(--c-card); color: inherit; font-weight: 700; } .days [aria-pressed='true'] { background: var(--k-gold); border-color: var(--k-gold); color: var(--k-ink); }
.plan { margin-top: 1rem; padding: .8rem 1rem; border-radius: .6rem; background: var(--c-soft); } ol { margin: 0; padding: 0; list-style: none; } li { display: grid; grid-template-columns: 1.7rem 7.2rem minmax(0, 1fr); gap: .3rem; padding: .3rem 0; border-top: 1px solid var(--c-line); line-height: 1.3; counter-increment: n; } li::before { content: counter(n) '.'; color: var(--t-dim); } small { color: var(--t-dim); }
</style>

<script setup>
import { computed } from 'vue';
import { clock, dayName, t } from '../i18n';
import { hourLines, ORDER, TIMES } from '../hours';
/** The office days and hours, chosen and not written. */
const props = defineProps({ form: Object });
const week = computed(() => props.form.data.week);
const set = (days, h) => { props.form.data.week = week.value.map((x, d) => (days.includes(d) ? h && [...h] : x)); };
const flip = (d) => set([d], week.value[d] ? null : week.value.find(Boolean) ?? ['08:00', '17:00']);
const time = (d, i, v) => { const h = [...week.value[d]]; h[i] = v; if (h[1] <= h[0]) h[1 - i] = i ? TIMES[Math.max(0, TIMES.indexOf(v) - 1)] : TIMES[Math.min(47, TIMES.indexOf(v) + 1)]; set([d], h); };
const quick = [[() => t('Monday to Friday', 'Jumatatu hadi Ijumaa'), [1, 2, 3, 4, 5]], [() => t('Monday to Saturday', 'Jumatatu hadi Jumamosi'), [1, 2, 3, 4, 5, 6]], [() => t('Every day', 'Kila siku'), ORDER]];
const fill = (days) => { const h = week.value.find(Boolean) ?? ['08:00', '17:00']; props.form.data.week = [0, 1, 2, 3, 4, 5, 6].map((d) => (days.includes(d) ? [...(week.value[d] ?? h)] : null)); };
const first = computed(() => ORDER.find((d) => week.value[d]));
const same = () => set(ORDER.filter((d) => week.value[d]), week.value[first.value]);
</script>

<template>
    <fieldset><legend class="h5 mb-1">{{ t('Office days and hours', 'Siku na saa za ofisi') }}</legend><p class="small text-secondary mb-2">{{ t('Tick the days the office is open, then choose the hours.', 'Weka alama siku ambazo ofisi iko wazi, kisha chagua saa.') }}</p>
        <div class="d-flex flex-wrap gap-2 mb-2"><button v-for="[l, days] in quick" :key="days.length" type="button" class="btn btn-sm btn-outline-primary" @click="fill(days)">{{ l() }}</button></div>
        <div v-for="d in ORDER" :key="d" class="day" :class="{ on: week[d] }"><div class="form-check mb-0"><input :id="`oh-${d}`" type="checkbox" class="form-check-input" :checked="!!week[d]" @change="flip(d)"><label :for="`oh-${d}`" class="form-check-label">{{ dayName(d) }}</label></div>
            <div v-if="week[d]" class="hours"><select class="form-select" :value="week[d][0]" :aria-label="dayName(d) + ', ' + t('opens', 'inafunguliwa')" @change="time(d, 0, $event.target.value)"><option v-for="x in TIMES.slice(0, 47)" :key="x" :value="x">{{ clock(x) }}</option></select><span>{{ t('to', 'hadi') }}</span><select class="form-select" :value="week[d][1]" :aria-label="dayName(d) + ', ' + t('closes', 'inafungwa')" @change="time(d, 1, $event.target.value)"><option v-for="x in TIMES.slice(1)" :key="x" :value="x">{{ clock(x) }}</option></select></div><span v-else class="text-secondary">{{ t('Closed', 'Imefungwa') }}</span></div>
        <button v-if="first !== undefined && week.filter(Boolean).length > 1" type="button" class="btn btn-link btn-sm p-0 mt-2" @click="same">{{ t('Use the hours of ', 'Tumia saa za ') + dayName(first) + t(' for all open days', ' kwa siku zote zilizo wazi') }}</button>
        <p v-if="first !== undefined" class="shown mb-0 mt-2"><span class="small text-secondary d-block">{{ t('Visitors will see:', 'Wageni wataona:') }}</span><b v-for="l in hourLines(week)" :key="l.days" class="d-block">{{ l.days }}: {{ l.time }}</b></p></fieldset>
</template>

<style scoped>.day { display: grid; grid-template-columns: 9rem minmax(0, 1fr); align-items: center; gap: .3rem .8rem; min-height: 54px; padding: .35rem 0; border-top: 1px solid var(--bs-border-color); } .on label { font-weight: 800; } .hours { display: flex; align-items: center; gap: .5rem; max-width: 27rem; } .hours select { min-width: 0; padding: .5rem 1.6rem .5rem .6rem; background-position: right .45rem center; } .shown { background: var(--c-soft); border-radius: .6rem; padding: .7rem .9rem; } @media (max-width: 575px) { .hours select { padding-right: 1.25rem; padding-left: .5rem; background-size: 12px; background-position: right .35rem center; font-size: .97rem; } .day:has(.hours) { grid-template-columns: minmax(0, 1fr); padding: .6rem 0; } }</style>

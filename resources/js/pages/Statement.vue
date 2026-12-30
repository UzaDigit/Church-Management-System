<script setup>
import { computed, watch } from 'vue';
import { me, usePage } from '../store';
import { date, locale, t, today } from '../i18n';
import { periodName, printAs } from '../period';
import { asQuery, inWords, useDates } from '../dates';
import StatementBody from '../components/StatementBody.vue';
const dates = useDates('month', Number(today().slice(8)) <= 7 ? -1 : 0);   // in the first week, the month that has just ended
const query = computed(() => asQuery(dates.value));
const page = usePage(() => `statement?${query.value}`, null);
watch(query, () => page.reload());
const s = computed(() => page.data);
const title = computed(() => (s.value.type === 'dates' ? inWords(s.value) : periodName(s.value.type, s.value.year, s.value.number)));
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 d-print-none"><h1>{{ t('Financial reports', 'Ripoti za fedha') }}</h1><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="!s" @click="printAs(`KDTC ${t('financial report', 'ripoti ya fedha')} ${title}`)">{{ t('PDF or print', 'PDF au chapisha') }}</button><a class="btn btn-primary" :href="`/export/statement.docx?${query}&lang=${locale.lang}`">{{ t('Word document', 'Hati ya Word') }}</a><a class="btn btn-outline-primary" :href="`/export/statement.csv?${query}`">{{ t('Download for Excel', 'Pakua kwa Excel') }}</a></div></div>
        <DateRange v-model="dates" bare />
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <article v-if="s" class="card paper"><div class="card-body p-3 p-lg-4">
            <header class="d-flex align-items-center gap-3 pb-3 mb-3"><img src="/logo.png" alt="KDTC" width="72" height="72"><div><b>Kingdom Discipleship Training Centre</b><h2 class="mb-1">{{ t('Financial report', 'Ripoti ya fedha') }}: {{ title }}</h2><span v-if="s.type !== 'dates'" class="text-secondary">{{ date(s.from) }} – {{ date(s.to) }}</span></div></header>
            <p v-if="!s.finished" class="fw-bold">{{ t('This period is not over. Figures are up to ', 'Kipindi hiki hakijaisha. Takwimu ni hadi ') }}{{ date(s.made_on) }}.</p>
            <StatementBody :s="s" />
            <div class="row signs"><div class="col-6"><span></span>{{ t('Prepared by (Treasurer)', 'Imeandaliwa na (Mhazini)') }}</div><div class="col-6"><span></span>{{ t('Approved by', 'Imeidhinishwa na') }}</div></div>
            <p class="small text-secondary mb-0 mt-3">{{ t('Made on', 'Imetolewa') }} {{ date(s.made_on) }}, {{ me.name }}</p>
        </div></article>
    </div>
</template>

<style scoped>
.paper header { border-bottom: 3px solid var(--k-gold); } .paper h2 { font-size: 1.6rem; }
.signs { margin-top: 3.5rem; } .signs span { display: block; border-top: 1px solid var(--t-act); margin-bottom: .3rem; max-width: 260px; }
@media print { .paper { border: 0; break-inside: auto; } .signs { break-inside: avoid; } }
</style>

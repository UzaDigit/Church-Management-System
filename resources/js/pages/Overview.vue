<script setup>
import { computed, ref, watch } from 'vue';
import { me, store, usePage } from '../store';
import { asQuery, useDates } from '../dates';
import { called, hello } from '../hello';
import LeadTiles from '../components/LeadTiles.vue';
import NextEvent from '../components/NextEvent.vue';
import { money, t, today } from '../i18n';
import { src } from '../source';
import ToDo from '../components/ToDo.vue';
import KpiBox from '../components/KpiBox.vue';
import AnalyticsPanel from '../components/AnalyticsPanel.vue';
import Announcements from '../components/Announcements.vue';
import ColumnChart from '../components/ColumnChart.vue';
import RecentActions from '../components/RecentActions.vue';
import { MONEY, moneyRows } from '../charts';
const r = computed(() => store.state.reports);
const span = (m) => [`${m}-01`, new Date(Date.UTC(+m.slice(0, 4), +m.slice(5, 7), 0)).toISOString().slice(0, 10)];
const flows = computed(() => MONEY().map((x, k) => ({ ...x, src: (i) => src(k ? 'spent' : 'income', {}, ...span(r.value.months[i].month)) })));
const dates = useDates(); const sums = usePage(() => `overview?${asQuery(dates.value)}`, {}); watch(dates, sums.reload); const n = (k, f = String) => (sums.data[k] === undefined ? '…' : f(sums.data[k])); const S = (k) => src(k, {}, dates.value.from || '2000-01-01', dates.value.to || today());
const deep = ref(false); const news = ref(null);
</script>

<template>
    <div class="overview d-grid"><h1 class="mb-0">{{ hello() }}, {{ called(me.name) }}</h1>
        <div class="first"><ToDo lead /><NextEvent lead /></div>
        <LeadTiles @announce="news.start()" />
        <div class="heading"><h2 class="h5 mb-0">{{ t('What happened', 'Yaliyofanyika') }}</h2><DateRange v-model="dates" /></div><p v-if="sums.problem" class="text-danger mb-0">{{ sums.problem }}</p>
        <div class="kpis"><KpiBox :value="n('income', money)" :label="t('Received', 'Mapato')" :src="S('income')" /><KpiBox :value="n('spent', money)" :label="t('Spent', 'Matumizi')" :src="S('spent')" /><KpiBox :value="n('joined')" :label="t('New members', 'Wanachama wapya')" :src="S('joined')" /><KpiBox :value="n('visits')" :label="t('Attendances', 'Mahudhurio')" :src="S('visits')" /></div>
        <h2 class="h5 mb-0 mt-2">{{ t('Today, all together', 'Hadi leo, kwa jumla') }}</h2>
        <div class="kpis"><KpiBox :value="r.members.active" :label="t('Active members', 'Wanachama hai')" :src="src('group', {}, today(), today())" /><KpiBox :value="money(r.received - r.spent)" :label="t('Balance, all funds', 'Salio, mifuko yote')" :src="src('balance', {}, '2000-01-01', today())" /></div>
        <div class="pair"><div class="card"><div class="card-body"><h2 class="card-title mb-2">{{ t('Money in and out, six months', 'Mapato na matumizi, miezi sita') }}</h2><ColumnChart :rows="moneyRows(r.months)" :series="flows" /></div></div>
            <RecentActions /></div>
        <Announcements ref="news" can-post />
        <div class="deep"><button type="button" class="btn btn-outline-primary w-100" :aria-expanded="deep" @click="deep = !deep">{{ deep ? t('Hide the advanced analytics', 'Ficha uchambuzi wa kina') : t('Show the advanced analytics', 'Onyesha uchambuzi wa kina') }}</button><AnalyticsPanel v-if="deep" inside class="mt-3" /></div></div>
</template>

<style scoped>
.heading { display: grid; gap: .5rem; grid-template-columns: minmax(0, 1fr); margin-top: .25rem; } @media (min-width: 768px) { .heading { grid-template-columns: minmax(0, 1fr) auto; align-items: center; } .heading .dates { justify-content: end; } .heading .dates:not(:has(> :nth-child(2))) { grid-template-columns: 260px; } }
.first { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); } @media (min-width: 992px) { .first { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: stretch; } }
.overview { grid-template-columns: minmax(0, 1fr); gap: 1rem; } .deep { padding-top: 1.25rem; margin-top: .25rem; border-top: 2px solid var(--bs-border-color); gap: 1rem !important; }
.pair { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
@media (min-width: 992px) { .pair { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
/* "PDF" of the analytics prints the analytics alone. */
@media print { .overview:has(.paper) > *:not(.deep) { display: none !important; } .deep { padding: 0; margin: 0; border: 0; } }
</style>

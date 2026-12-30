<script setup>
import { computed, ref } from 'vue';
import { me, store } from '../store';
import { hello } from '../hello';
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
const month = computed(() => r.value.months.at(-1));
const deep = ref(false); const news = ref(null);
</script>

<template>
    <div class="overview d-grid"><h1 class="mb-0">{{ hello() }}, {{ me.name.split(' ')[0] }}</h1>
        <div class="first"><ToDo lead /><NextEvent lead /></div>
        <LeadTiles @announce="news.start()" />
        <h2 class="h5 mb-0 mt-2">{{ t('KDTC now', 'KDTC kwa sasa') }}</h2>
        <div class="kpis"><KpiBox :value="r.members.active" :label="t('Active members', 'Wanachama hai')" :src="src('group', {}, today(), today())" /><KpiBox :value="money(month.in)" :label="t('Received this month', 'Mapato mwezi huu')" :src="src('income', {}, ...span(month.month))" /><KpiBox :value="money(month.out)" :label="t('Spent this month', 'Matumizi mwezi huu')" :src="src('spent', {}, ...span(month.month))" /><KpiBox :value="money(r.received - r.spent)" :label="t('Balance, all funds', 'Salio, mifuko yote')" :src="src('balance', {}, '2000-01-01', today())" /></div>
        <div class="pair"><div class="card"><div class="card-body"><h2 class="card-title mb-2">{{ t('Money in and out, six months', 'Mapato na matumizi, miezi sita') }}</h2><ColumnChart :rows="moneyRows(r.months)" :series="flows" /></div></div>
            <RecentActions /></div>
        <Announcements ref="news" can-post />
        <div class="deep"><button type="button" class="btn btn-outline-primary w-100" :aria-expanded="deep" @click="deep = !deep">{{ deep ? t('Hide the advanced analytics', 'Ficha uchambuzi wa kina') : t('Show the advanced analytics', 'Onyesha uchambuzi wa kina') }}</button><AnalyticsPanel v-if="deep" inside class="mt-3" /></div></div>
</template>

<style scoped>
.first { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); } @media (min-width: 992px) { .first { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: stretch; } }
.overview { grid-template-columns: minmax(0, 1fr); gap: 1rem; } .deep { padding-top: 1.25rem; margin-top: .25rem; border-top: 2px solid var(--bs-border-color); gap: 1rem !important; }
.pair { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
@media (min-width: 992px) { .pair { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
/* "PDF" of the analytics prints the analytics alone. */
@media print { .overview:has(.paper) > *:not(.deep) { display: none !important; } .deep { padding: 0; margin: 0; border: 0; } }
</style>

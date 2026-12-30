<script setup>
import { computed } from 'vue';
import { store } from '../store';
import { money, t, today } from '../i18n';
import { src } from '../source';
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
const todo = computed(() => [
    [r.value.members.pending, t('membership requests', 'maombi ya uanachama'), 'members'], [store.state.expenses.filter((e) => e.status === 'requested').length, t('expense requests', 'maombi ya matumizi'), 'expenses'], [store.state.counts.partners, t('churches and organisations to answer', 'makanisa na taasisi za kujibu'), 'partners'], [store.state.counts.care, t('follow-ups to do', 'ufuatiliaji wa kufanya'), 'care'],
    [store.state.testimonies.filter((x) => x.status === 'pending').length, t('testimonies to review', 'shuhuda za kukagua'), 'testimonies'], [store.state.pending_contributions.length, t('contributions to confirm', 'michango ya kuthibitisha'), 'finance']]);
</script>

<template>
    <div class="overview d-grid"><h1 class="mb-0">{{ t('Overview', 'Muhtasari') }}</h1>
        <div class="kpis"><KpiBox :value="r.members.active" :label="t('Active members', 'Wanachama hai')" :src="src('group', {}, today(), today())" /><KpiBox :value="money(month.in)" :label="t('Received this month', 'Mapato mwezi huu')" :src="src('income', {}, ...span(month.month))" /><KpiBox :value="money(month.out)" :label="t('Spent this month', 'Matumizi mwezi huu')" :src="src('spent', {}, ...span(month.month))" /><KpiBox :value="money(r.received - r.spent)" :label="t('Balance, all funds', 'Salio, mifuko yote')" :src="src('balance', {}, '2000-01-01', today())" /></div>
        <section :aria-label="t('Needs attention', 'Yanahitaji hatua')"><div class="todo"><RouterLink v-for="[n, label, to] in todo" :key="to" :to="{ name: to }" :class="{ some: n }"><b>{{ n }}</b><span>{{ label }}</span><i aria-hidden="true">›</i></RouterLink></div></section>
        <RouterLink :to="{ name: 'class-comparison' }" class="tests"><span><b>{{ t('Tests of the classes', 'Majaribio ya madarasa') }}</b><small>{{ t('Open or close the Pre-Test and the test after the class, and see the results', 'Fungua au funga jaribio la awali na la baada ya darasa, na uone matokeo') }}</small></span><i aria-hidden="true">›</i></RouterLink>
        <div class="pair"><div class="card"><div class="card-body"><h2 class="card-title mb-2">{{ t('Money in and out, six months', 'Mapato na matumizi, miezi sita') }}</h2><ColumnChart :rows="moneyRows(r.months)" :series="flows" /></div></div>
            <RecentActions /></div>
        <Announcements can-post />
        <AnalyticsPanel inside class="deep" /></div>
</template>

<style scoped>
.tests { display: flex; align-items: center; gap: 1rem; padding: .9rem 1.1rem; border-radius: .75rem; background: var(--k-gold); color: var(--k-ink); text-decoration: none; line-height: 1.3; } .tests b { display: block; font-size: 1.15rem; } .tests small { display: block; } .tests i { margin-left: auto; font-style: normal; font-size: 1.6rem; }
@media print { .tests { display: none; } }
.overview { grid-template-columns: minmax(0, 1fr); gap: 1rem; } .deep { padding-top: 1.25rem; margin-top: .25rem; border-top: 2px solid var(--bs-border-color); gap: 1rem !important; }
.todo { display: grid; gap: .8rem; grid-template-columns: repeat(2, minmax(0, 1fr)); } .todo a { display: flex; align-items: center; gap: .75rem; padding: .7rem .9rem; min-height: 64px; border: 1px solid var(--bs-border-color); border-radius: .75rem; background: var(--c-card); color: var(--t-dim); text-decoration: none; line-height: 1.2; } .todo b { font-size: 1.5rem; font-weight: 900; } .todo i { margin-left: auto; font-style: normal; font-size: 1.4rem; } .todo .some { color: inherit; border-color: var(--k-gold); box-shadow: inset 4px 0 0 var(--k-gold); } .todo a:hover { background: var(--c-soft); }
.pair { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
@media (min-width: 992px) { .todo { grid-template-columns: repeat(3, minmax(0, 1fr)); } .pair { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
@media (max-width: 575px) { .todo a { padding: .6rem .7rem; gap: .5rem; } .todo i { display: none; } }
/* "PDF" of the analytics prints the analytics alone. */
@media print { .overview:has(.paper) > *:not(.deep) { display: none !important; } .deep { padding: 0; margin: 0; border: 0; } }
</style>

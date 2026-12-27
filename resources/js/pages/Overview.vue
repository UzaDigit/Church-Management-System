<script setup>
import { computed } from 'vue';
import { store } from '../store';
import { money, t } from '../i18n';
import AnalyticsPanel from '../components/AnalyticsPanel.vue';
import Announcements from '../components/Announcements.vue';
import ColumnChart from '../components/ColumnChart.vue';
import RecentActions from '../components/RecentActions.vue';
import { MONEY, moneyRows } from '../charts';
const r = computed(() => store.state.reports);
const month = computed(() => r.value.months.at(-1));
const todo = computed(() => [
    [r.value.members.pending, t('membership requests', 'maombi ya uanachama'), 'members'], [store.state.expenses.filter((e) => e.status === 'requested').length, t('expense requests', 'maombi ya matumizi'), 'expenses'], [store.state.counts.partners, t('churches and organisations to answer', 'makanisa na taasisi za kujibu'), 'partners'], [store.state.counts.care, t('follow-ups to do', 'ufuatiliaji wa kufanya'), 'care'],
    [store.state.testimonies.filter((x) => x.status === 'pending').length, t('testimonies to review', 'shuhuda za kukagua'), 'testimonies'], [store.state.pending_contributions.length, t('contributions to confirm', 'michango ya kuthibitisha'), 'finance']]);
</script>

<template>
    <div class="overview d-grid"><h1 class="mb-0">{{ t('Overview', 'Muhtasari') }}</h1>
        <div class="kpis"><div><b>{{ r.members.active }}</b><span>{{ t('Active members', 'Wanachama hai') }}</span></div><div><b class="num">{{ money(month.in) }}</b><span>{{ t('Received this month', 'Mapato mwezi huu') }}</span></div><div><b class="num">{{ money(month.out) }}</b><span>{{ t('Spent this month', 'Matumizi mwezi huu') }}</span></div><div><b class="num">{{ money(r.received - r.spent) }}</b><span>{{ t('Balance, all funds', 'Salio, mifuko yote') }}</span></div></div>
        <section :aria-label="t('Needs attention', 'Yanahitaji hatua')"><div class="todo"><RouterLink v-for="[n, label, to] in todo" :key="to" :to="{ name: to }" :class="{ some: n }"><b>{{ n }}</b><span>{{ label }}</span><i aria-hidden="true">›</i></RouterLink></div></section>
        <div class="pair"><div class="card"><div class="card-body"><h2 class="card-title mb-2">{{ t('Money in and out, six months', 'Mapato na matumizi, miezi sita') }}</h2><ColumnChart :rows="moneyRows(r.months)" :series="MONEY()" /></div></div>
            <RecentActions /></div>
        <Announcements can-post />
        <AnalyticsPanel inside class="deep" /></div>
</template>

<style scoped>
.overview { grid-template-columns: minmax(0, 1fr); gap: 1rem; } .deep { padding-top: 1.25rem; margin-top: .25rem; border-top: 2px solid var(--bs-border-color); gap: 1rem !important; }
.todo { display: grid; gap: .8rem; grid-template-columns: repeat(2, minmax(0, 1fr)); } .todo a { display: flex; align-items: center; gap: .75rem; padding: .7rem .9rem; min-height: 64px; border: 1px solid var(--bs-border-color); border-radius: .75rem; background: var(--c-card); color: var(--t-dim); text-decoration: none; line-height: 1.2; } .todo b { font-size: 1.5rem; font-weight: 900; } .todo i { margin-left: auto; font-style: normal; font-size: 1.4rem; } .todo .some { color: inherit; border-color: var(--k-gold); box-shadow: inset 4px 0 0 var(--k-gold); } .todo a:hover { background: var(--c-soft); }
.pair { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
@media (min-width: 992px) { .todo { grid-template-columns: repeat(3, minmax(0, 1fr)); } .pair { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
@media (max-width: 575px) { .todo a { padding: .6rem .7rem; gap: .5rem; } .todo i { display: none; } }
/* "PDF" of the analytics prints the analytics alone. */
@media print { .overview:has(.paper) > *:not(.deep) { display: none !important; } .deep { padding: 0; margin: 0; border: 0; } }
</style>

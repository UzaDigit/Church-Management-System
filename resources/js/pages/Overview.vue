<script setup>
import { computed } from 'vue';
import { store } from '../store';
import { date, money, t } from '../i18n';
import AnalyticsPanel from '../components/AnalyticsPanel.vue';
import Announcements from '../components/Announcements.vue';
import ColumnChart from '../components/ColumnChart.vue';
import { MONEY, moneyRows } from '../charts';
const r = computed(() => store.state.reports);
const month = computed(() => r.value.months.at(-1));
const todo = computed(() => [
    [r.value.members.pending, t('membership requests', 'maombi ya uanachama'), 'members'], [store.state.expenses.filter((e) => e.status === 'requested').length, t('expense requests', 'maombi ya matumizi'), 'expenses'],
    [store.state.testimonies.filter((x) => x.status === 'pending').length, t('testimonies to review', 'shuhuda za kukagua'), 'testimonies'], [store.state.pending_contributions.length, t('contributions to confirm', 'michango ya kuthibitisha'), 'finance']]);
</script>

<template>
    <div class="overview d-grid gap-4"><h1>{{ t('Overview', 'Muhtasari') }}</h1>
        <div class="kpis"><div><b>{{ r.members.active }}</b><span>{{ t('Active members', 'Wanachama hai') }}</span></div><div><b class="num">{{ money(month.in) }}</b><span>{{ t('Received this month', 'Mapato mwezi huu') }}</span></div><div><b class="num">{{ money(month.out) }}</b><span>{{ t('Spent this month', 'Matumizi mwezi huu') }}</span></div><div><b class="num">{{ money(r.received - r.spent) }}</b><span>{{ t('Balance, all funds', 'Salio, mifuko yote') }}</span></div></div>
        <div class="row g-4">
            <div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Needs attention', 'Yanahitaji hatua') }}</h2><div v-for="[n, label, to] in todo" :key="to" class="list-row"><div><b>{{ n }}</b> {{ label }}</div><RouterLink class="btn btn-sm btn-outline-primary" :to="{ name: to }">{{ t('Open', 'Fungua') }}</RouterLink></div></div></div></div>
            <div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Money in and out, six months', 'Mapato na matumizi, miezi sita') }}</h2><ColumnChart :rows="moneyRows(r.months)" :series="MONEY()" /></div></div></div>
        </div>
        <AnalyticsPanel inside class="deep" />
        <div class="row g-4">
            <div class="col-xl-6"><Announcements can-post /></div>
            <div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Recent actions', 'Hatua za karibuni') }}</h2><div v-for="a in store.state.audit" :key="a.id" class="list-row"><div>{{ a.action }} <b>{{ a.subject }}</b><div class="small text-secondary">{{ a.by }} · {{ date(a.at) }}, {{ a.at.slice(11) }}</div></div></div><p v-if="!store.state.audit.length" class="text-secondary mb-0">{{ t('Approvals and payments are recorded here.', 'Idhini na malipo yanarekodiwa hapa.') }}</p></div></div></div>
        </div></div>
</template>

<style scoped>
.overview { grid-template-columns: minmax(0, 1fr); } .deep { padding-top: 1.75rem; margin-top: .5rem; border-top: 2px solid var(--bs-border-color); }
/* "PDF" of the analytics prints the analytics alone. */
@media print { .overview:has(.paper) > *:not(.deep) { display: none !important; } .deep { padding: 0; margin: 0; border: 0; } }
</style>

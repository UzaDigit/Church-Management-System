<script setup>
import { computed } from 'vue';
import { department, store } from '../store';
import { date, money, t, tr } from '../i18n';
import MoneyChart from '../components/MoneyChart.vue';
const r = computed(() => store.state.reports);
const top = computed(() => r.value.by_department[0]?.total || 1);
const print = () => window.print();
</script>

<template>
    <div class="d-grid gap-4"><div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Reports', 'Ripoti') }}</h1><button class="btn btn-outline-primary d-print-none" @click="print">{{ t('Print or save as PDF', 'Chapisha au hifadhi PDF') }}</button></div>
        <div class="kpis"><div><b class="num">{{ money(r.received) }}</b><span>{{ t('Received in total', 'Jumla ya mapato') }}</span></div><div><b class="num">{{ money(r.spent) }}</b><span>{{ t('Spent in total', 'Jumla ya matumizi') }}</span></div><div><b class="num">{{ money(r.received - r.spent) }}</b><span>{{ t('Balance', 'Salio') }}</span></div></div>
        <div class="row g-4">
            <div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Money in and out, six months', 'Mapato na matumizi, miezi sita') }}</h2><MoneyChart /></div></div></div>
            <div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Spending by department', 'Matumizi kwa idara') }}</h2><div v-for="d in r.by_department" :key="d.department_id" class="mb-3"><div class="d-flex justify-content-between"><span>{{ tr(department(d.department_id)) }}</span><b class="num">{{ money(d.total) }}</b></div><div class="progress"><div class="progress-bar" :style="{ width: (d.total / top) * 100 + '%' }"></div></div></div><p v-if="!r.by_department.length" class="text-secondary mb-0">{{ t('No spending yet.', 'Bado hakuna matumizi.') }}</p></div></div></div>
            <div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Attendance per session', 'Mahudhurio kwa kipindi') }}</h2><div v-for="a in r.attendance" :key="a.title_sw + a.starts_on" class="list-row"><div>{{ tr(a, 'title') }}<div class="small text-secondary">{{ date(a.starts_on) }}</div></div><b>{{ a.attended }}</b></div><p v-if="!r.attendance.length" class="text-secondary mb-0">{{ t('No attendance recorded yet.', 'Bado hakuna mahudhurio.') }}</p></div></div></div>
            <div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Membership', 'Uanachama') }}</h2><div class="list-row"><span>{{ t('Active', 'Hai') }}</span><b>{{ r.members.active }}</b></div><div class="list-row"><span>{{ t('Waiting', 'Wanasubiri') }}</span><b>{{ r.members.pending }}</b></div><div class="list-row"><span>{{ t('Completed the 10 weeks', 'Wamemaliza wiki 10') }}</span><b>{{ r.members.completed }}</b></div></div></div></div>
        </div></div>
</template>

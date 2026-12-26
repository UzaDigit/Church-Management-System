<script setup>
import { computed, ref, watch } from 'vue';
import { usePage } from '../store';
import { CATEGORIES } from '../labels';
import { date, money, monthShort, t, today, tr } from '../i18n';
import { IN, MONEY, OUT, moneyRows } from '../charts';
import BarList from '../components/BarList.vue';
import ColumnChart from '../components/ColumnChart.vue';
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const now = new Date();
const first = (back) => iso(new Date(now.getFullYear(), now.getMonth() - back, 1));
const presets = computed(() => [[t('This month', 'Mwezi huu'), first(0)], [t('3 months', 'Miezi 3'), first(2)], [t('6 months', 'Miezi 6'), first(5)], [t('This year', 'Mwaka huu'), `${now.getFullYear()}-01-01`], [t('12 months', 'Miezi 12'), first(11)]]);
const from = ref(first(5)); const to = ref(today()); const tab = ref('finance');
const query = computed(() => `from=${from.value}&to=${to.value}`);
const page = usePage(() => `report?${query.value}`, null);
let wait; watch(query, () => { clearTimeout(wait); wait = setTimeout(page.reload, 300); });
const f = computed(() => page.data.finance); const m = computed(() => page.data.members); const a = computed(() => page.data.activities); const c = computed(() => page.data.community);
const change = (is, was) => { if (!was) return t('nothing to compare with', 'hakuna cha kulinganisha'); const p = Math.round(((is - was) / was) * 100); return `${p > 0 ? '+' : ''}${p}% ${t('against the period before', 'dhidi ya kipindi kilichopita')}`; };
const label = (mo) => ({ label: monthShort(mo.month), title: `${monthShort(mo.month)} ${mo.month.slice(0, 4)}` });
const limits = (rows) => rows.map((x) => ({ label: tr(x), value: x.spent, note: x.budget ? `${t('budget', 'bajeti')} ${money(x.budget)}` : '' }));
const tabs = computed(() => [['finance', t('Finance', 'Fedha')], ['members', t('Members', 'Wanachama')], ['activities', t('Activities', 'Shughuli')], ['community', t('Community', 'Huduma')]]);
const print = () => window.print();
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Analytics', 'Takwimu') }}</h1><div class="d-flex flex-wrap gap-2 d-print-none"><a class="btn btn-outline-primary" :href="`/export/report.csv?${query}`">{{ t('Download for Excel', 'Pakua kwa Excel') }}</a><button class="btn btn-outline-primary" @click="print">{{ t('Print or save as PDF', 'Chapisha au hifadhi PDF') }}</button></div></div>
        <div class="d-print-none d-grid gap-2"><div class="d-flex flex-wrap gap-2"><button v-for="[name, start] in presets" :key="start + name" class="btn btn-sm" :class="from === start && to === today() ? 'btn-dark' : 'btn-outline-primary'" @click="from = start; to = today()">{{ name }}</button></div><div class="d-flex flex-wrap gap-2 align-items-center"><input v-model="from" type="date" class="form-control w-auto" :max="to" :aria-label="t('From', 'Kuanzia')"><span>{{ t('to', 'hadi') }}</span><input v-model="to" type="date" class="form-control w-auto" :min="from" :aria-label="t('To', 'Hadi')"></div></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.data">
            <p class="d-none d-print-block mb-0">{{ date(page.data.from) }} – {{ date(page.data.to) }}</p>
            <div class="d-flex gap-2 overflow-auto d-print-none"><button v-for="[k, name] in tabs" :key="k" class="btn flex-shrink-0" :class="tab === k ? 'btn-primary' : 'btn-outline-primary'" @click="tab = k">{{ name }}</button></div>

            <template v-if="tab === 'finance'">
                <div class="kpis"><div><b class="num">{{ money(f.received) }}</b><span>{{ t('Received', 'Mapato') }}<br>{{ change(f.received, f.received_before) }}</span></div><div><b class="num">{{ money(f.spent) }}</b><span>{{ t('Spent', 'Matumizi') }}<br>{{ change(f.spent, f.spent_before) }}</span></div><div><b class="num">{{ money(f.received - f.spent) }}</b><span>{{ t('Left over in this period', 'Ziada ya kipindi hiki') }}</span></div><div><b class="num">{{ f.givers }}</b><span>{{ t('members gave,', 'wanachama wamechangia,') }} {{ f.gifts }} {{ t('contributions', 'michango') }}</span></div></div>
                <div class="row g-4">
                    <div class="col-12"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Money in and out', 'Mapato na matumizi') }}</h2><ColumnChart :rows="moneyRows(f.months)" :series="MONEY()" /></div></div></div>
                    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('Spending by project', 'Matumizi kwa mradi') }}</h2><BarList money :color="OUT" :rows="limits(f.projects)" /></div></div></div>
                    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('Spending by department', 'Matumizi kwa idara') }}</h2><BarList money :color="OUT" :rows="limits(f.departments)" /></div></div></div>
                    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('Received by fund', 'Mapato kwa mfuko') }}</h2><BarList money :color="IN" :rows="f.funds.map((x) => ({ label: tr(x), value: x.received, note: t('balance now ', 'salio sasa ') + money(x.balance) }))" /></div></div></div>
                    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('How people pay', 'Njia za malipo') }}</h2><BarList money :color="IN" :rows="f.methods" /><h2 class="card-title mt-4 mb-2">{{ t('Pledges, all open', 'Ahadi zote') }}</h2><BarList v-if="f.pledged" money :color="IN" :rows="[{ label: t('Paid so far', 'Zimelipwa'), value: f.pledges_paid, limit: f.pledged, note: t('of ', 'kati ya ') + money(f.pledged) + ', ' + f.pledges + ' ' + t('pledges', 'ahadi') }]" /><p v-else class="text-secondary mb-0">{{ t('No pledges yet.', 'Bado hakuna ahadi.') }}</p></div></div></div>
                </div>
            </template>

            <template v-else-if="tab === 'members'">
                <div class="kpis"><div><b>{{ m.active }}</b><span>{{ t('Active members', 'Wanachama hai') }}</span></div><div><b>{{ m.joined }}</b><span>{{ t('Joined in this period', 'Wamejiunga kipindi hiki') }}</span></div><div><b>{{ m.graduated }}</b><span>{{ t('Completed ten weeks in this period', 'Wamemaliza wiki 10 kipindi hiki') }}</span></div><div><b>{{ m.pending }}</b><span>{{ t('Waiting for approval', 'Wanasubiri idhini') }}</span></div></div>
                <div class="row g-4">
                    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('Active members, month by month', 'Wanachama hai, mwezi kwa mwezi') }}</h2><ColumnChart unit="" :rows="m.growth.map((x) => ({ ...label(x), values: [x.total] }))" :series="[{ name: t('Members', 'Wanachama'), color: IN }]" /></div></div></div>
                    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('New members per month', 'Wanachama wapya kwa mwezi') }}</h2><ColumnChart unit="" :rows="m.growth.map((x) => ({ ...label(x), values: [x.joined] }))" :series="[{ name: t('Joined', 'Waliojiunga'), color: IN }]" /></div></div></div>
                    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('Progress in the ten weeks', 'Hatua kwenye wiki kumi') }}</h2><BarList :rows="m.journey.map((x) => ({ label: x.from === 0 ? t('Not started', 'Hawajaanza') : x.from === 10 ? t('Completed', 'Wamemaliza') : t(`Weeks ${x.from} to ${x.to}`, `Wiki ${x.from} hadi ${x.to}`), value: x.value }))" /></div></div></div>
                    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('By department', 'Kwa idara') }}</h2><BarList :rows="m.departments.map((x) => ({ label: tr(x), value: x.value }))" /></div></div></div>
                    <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('By region', 'Kwa mkoa') }}</h2><BarList :rows="m.regions.map((x) => ({ label: x.label || t('Not given', 'Haijajazwa'), value: x.value }))" /></div></div></div>
                    <div v-if="m.centres.length" class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('By partner centre', 'Kwa kituo cha kanisa mshirika') }}</h2><BarList :rows="m.centres" /></div></div></div>
                </div>
            </template>

            <template v-else-if="tab === 'activities'">
                <div class="kpis"><div><b>{{ a.held }}</b><span>{{ t('Activities held', 'Shughuli zilizofanyika') }}</span></div><div><b>{{ a.recorded }}</b><span>{{ t('with attendance recorded', 'zenye mahudhurio yaliyorekodiwa') }}</span></div><div><b>{{ a.average }}</b><span>{{ t('Average attendance', 'Wastani wa mahudhurio') }}</span></div><div><b>{{ a.visits }}</b><span>{{ t('Attendances in total', 'Jumla ya mahudhurio') }}</span></div></div>
                <div class="row g-4"><div class="col-12"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Attendance per session', 'Mahudhurio kwa kipindi') }}</h2><ColumnChart unit="" :rows="a.sessions.map((x) => ({ label: date(x.starts_on).replace(/ \d{4}$/, ''), title: tr(x, 'title') + ', ' + date(x.starts_on), values: [x.attended] }))" :series="[{ name: t('People who came', 'Waliohudhuria'), color: IN }]" /></div></div></div><div class="col-12"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Average by activity', 'Wastani kwa shughuli') }}</h2><BarList :rows="a.kinds.map((x) => ({ label: tr(x), value: x.value, note: x.sessions + ' ' + t('sessions', 'vipindi') }))" /></div></div></div></div>
            </template>

            <template v-else>
                <div class="kpis"><div><b>{{ c.testimonies }}</b><span>{{ t('Testimonies approved,', 'Shuhuda zilizokubaliwa,') }} {{ c.public }} {{ t('public', 'kwa umma') }}</span></div><div><b>{{ c.prayers }}</b><span>{{ t('Prayer requests,', 'Maombi,') }} {{ c.answered }} {{ t('answered', 'yamejibiwa') }}</span></div><div><b>{{ c.classes }}</b><span>{{ t('Classes running', 'Madarasa yanayoendelea') }}</span></div><div><b>{{ c.tasks_done }}</b><span>{{ t('Tasks finished,', 'Kazi zilizokamilika,') }} {{ c.tasks_open }} {{ t('open', 'zimebaki') }}, {{ c.tasks_late }} {{ t('late', 'zimechelewa') }}</span></div></div>
                <div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Testimonies by subject', 'Shuhuda kwa mada') }}</h2><BarList :rows="Object.entries(c.categories).map(([k, v]) => ({ label: CATEGORIES[k](), value: +v }))" /></div></div>
            </template>
        </template>
    </div>
</template>

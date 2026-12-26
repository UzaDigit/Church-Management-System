<script setup>
import { computed, ref, watch } from 'vue';
import { me, usePage } from '../store';
import { NATURES } from '../labels';
import { date, locale, monthShort, t, today, tr } from '../i18n';
import { MONEY, moneyRows, signed } from '../charts';
import ColumnChart from '../components/ColumnChart.vue';
const [year0, month0] = today().split('-').map(Number);
const LENGTH = { month: 1, quarter: 3, half: 6, year: 12 };
const type = ref('month'); const year = ref(year0); const number = ref(month0);
watch(type, (k) => { number.value = year.value === year0 ? Math.ceil(month0 / LENGTH[k]) : 1; });
const mm = (n) => monthShort(`2000-${String(n).padStart(2, '0')}`);
const name = (k, y, n) => (k === 'month' ? `${date(`${y}-${String(n).padStart(2, '0')}-01`, true)}` : k === 'quarter' ? `${t('Quarter', 'Robo ya')} ${n}, ${y}` : k === 'half' ? `${n === 1 ? t('First half of', 'Nusu ya kwanza ya') : t('Second half of', 'Nusu ya pili ya')} ${y}` : `${t('Year', 'Mwaka')} ${y}`);
const choices = computed(() => Array.from({ length: 12 / LENGTH[type.value] }, (_, i) => { const l = LENGTH[type.value]; return { value: i + 1, label: type.value === 'month' ? mm(i + 1) : `${i + 1} (${mm(i * l + 1)}–${mm((i + 1) * l)})` }; }));
const query = computed(() => `type=${type.value}&year=${year.value}&number=${number.value}`);
const page = usePage(() => `statement?${query.value}`, null);
watch(query, () => page.reload());
const s = computed(() => page.data);
const title = computed(() => name(s.value.type, s.value.year, s.value.number));
const move = (step) => { const last = 12 / LENGTH[type.value]; let n = number.value + step; if (n < 1) { year.value -= 1; n = last; } else if (n > last) { year.value += 1; n = 1; } number.value = n; };
const print = () => { const old = document.title; document.title = `KDTC ${title.value}`; window.print(); document.title = old; };
const types = computed(() => [['month', t('Monthly', 'Mwezi')], ['quarter', t('Quarterly', 'Robo mwaka')], ['half', t('Six months', 'Miezi sita')], ['year', t('Yearly', 'Mwaka')]]);
const words = computed(() => { const d = s.value.income - s.value.spent; const big = [...s.value.projects].sort((a, b) => b.out - a.out)[0]; const m = (n) => `TZS ${Math.abs(n).toLocaleString('en-US')}`; if (!s.value.income && !s.value.spent) return t('No money was recorded in this period.', 'Hakuna fedha zilizorekodiwa kipindi hiki.');
    return locale.lang === 'sw' ? `KDTC ilipokea ${m(s.value.income)} na kutumia ${m(s.value.spent)}, hivyo kuna ${d >= 0 ? 'ziada' : 'upungufu'} wa ${m(d)}.${big?.out ? ` Matumizi makubwa yalikuwa ${tr(big)} (${m(big.out)}).` : ''}`.replace('ziada wa', 'ziada ya') : `KDTC received ${m(s.value.income)} and spent ${m(s.value.spent)}, ${d >= 0 ? 'a surplus' : 'a shortfall'} of ${m(d)}.${big?.out ? ` The largest spending was ${tr(big)} (${m(big.out)}).` : ''}`; });
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 d-print-none"><h1>{{ t('Financial reports', 'Ripoti za fedha') }}</h1><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="!s" @click="print">{{ t('Save as PDF or print', 'Hifadhi PDF au chapisha') }}</button><a class="btn btn-outline-primary" :href="`/export/statement.csv?${query}`">{{ t('Download for Excel', 'Pakua kwa Excel') }}</a></div></div>
        <div class="d-grid gap-2 d-print-none">
            <div class="d-flex flex-wrap gap-2"><button v-for="[k, label] in types" :key="k" class="btn" :class="type === k ? 'btn-dark' : 'btn-outline-primary'" @click="type = k">{{ label }}</button></div>
            <div class="d-flex flex-wrap gap-2 align-items-center"><button class="btn btn-outline-primary" :aria-label="t('Previous period', 'Kipindi kilichopita')" @click="move(-1)">‹</button><select v-if="type !== 'year'" v-model="number" class="form-select w-auto" :aria-label="t('Period', 'Kipindi')"><option v-for="c in choices" :key="c.value" :value="c.value">{{ c.label }}</option></select><select v-model="year" class="form-select w-auto" :aria-label="t('Year', 'Mwaka')"><option v-for="y in Array.from({ length: Math.max(year0, year) - 2023 }, (_, i) => Math.max(year0, year) - i)" :key="y" :value="y">{{ y }}</option></select><button class="btn btn-outline-primary" :aria-label="t('Next period', 'Kipindi kinachofuata')" @click="move(1)">›</button></div>
        </div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <article v-if="s" class="card paper"><div class="card-body p-3 p-lg-4">
            <header class="d-flex align-items-center gap-3 pb-3 mb-3"><img src="/logo.png" alt="KDTC" width="72" height="72"><div><b>Kingdom Discipleship Training Centre</b><h2 class="mb-1">{{ t('Financial report', 'Ripoti ya fedha') }}: {{ title }}</h2><span class="text-secondary">{{ date(s.from) }} – {{ date(s.to) }}</span></div></header>
            <p v-if="!s.finished" class="fw-bold">{{ t('This period is not over. Figures are up to ', 'Kipindi hiki hakijaisha. Takwimu ni hadi ') }}{{ date(s.made_on) }}.</p>
            <p class="fs-5">{{ words }}</p>
            <div class="kpis mb-4"><div><b class="num">{{ signed(s.opening) }}</b><span>{{ t('Opening balance', 'Salio la kuanzia') }}</span></div><div><b class="num">{{ signed(s.income) }}</b><span>{{ t('Income', 'Mapato') }}</span></div><div><b class="num">{{ signed(s.spent) }}</b><span>{{ t('Expenses', 'Matumizi') }}</span></div><div><b class="num">{{ signed(s.closing) }}</b><span>{{ t('Closing balance', 'Salio la kufunga') }}</span></div></div>
            <p class="small text-secondary">{{ t('All amounts in Tanzanian shillings (TZS).', 'Kiasi chote ni kwa shilingi za Tanzania (TZS).') }}</p>

            <table class="table"><thead><tr><th>{{ t('Income', 'Mapato') }}</th><th class="text-end">{{ t('This period', 'Kipindi hiki') }}</th><th class="text-end">{{ t('Previous', 'Kilichopita') }}</th></tr></thead>
                <tbody><tr v-for="f in s.funds.filter((x) => x.in || x.in_before)" :key="f.name_sw"><td>{{ tr(f) }}</td><td class="text-end num">{{ signed(f.in) }}</td><td class="text-end num text-secondary">{{ signed(f.in_before) }}</td></tr><tr v-if="!s.income && !s.income_before"><td colspan="3" class="text-secondary">{{ t('None', 'Hakuna') }}</td></tr></tbody>
                <tfoot><tr><th>{{ t('Total income', 'Jumla ya mapato') }}</th><th class="text-end num">{{ signed(s.income) }}</th><th class="text-end num">{{ signed(s.income_before) }}</th></tr></tfoot></table>
            <table class="table"><thead><tr><th>{{ t('Expenses by project', 'Matumizi kwa mradi') }}</th><th class="text-end">{{ t('This period', 'Kipindi hiki') }}</th><th class="text-end">{{ t('Previous', 'Kilichopita') }}</th></tr></thead>
                <tbody><tr v-for="p in s.projects" :key="p.name_sw"><td>{{ tr(p) }} <span class="small text-secondary">{{ NATURES[p.nature]() }}</span></td><td class="text-end num">{{ signed(p.out) }}</td><td class="text-end num text-secondary">{{ signed(p.out_before) }}</td></tr><tr v-if="!s.projects.length"><td colspan="3" class="text-secondary">{{ t('None', 'Hakuna') }}</td></tr></tbody>
                <tfoot><tr><th>{{ t('Total expenses', 'Jumla ya matumizi') }}</th><th class="text-end num">{{ signed(s.spent) }}</th><th class="text-end num">{{ signed(s.spent_before) }}</th></tr><tr class="result"><th>{{ s.income >= s.spent ? t('Surplus', 'Ziada') : t('Shortfall', 'Upungufu') }}</th><th class="text-end num">{{ signed(s.income - s.spent) }}</th><th class="text-end num">{{ signed(s.income_before - s.spent_before) }}</th></tr></tfoot></table>

            <section v-if="s.months.length > 1" class="mb-4 keep"><h3 class="h5 mb-3">{{ t('Month by month', 'Mwezi kwa mwezi') }}</h3><ColumnChart :rows="moneyRows(s.months)" :series="MONEY()" /></section>

            <h3 class="h5">{{ t('Movement of each fund', 'Mwenendo wa kila mfuko') }}</h3>
            <table class="table stack"><thead><tr><th>{{ t('Fund', 'Mfuko') }}</th><th class="text-end">{{ t('Opening', 'Kuanzia') }}</th><th class="text-end">{{ t('In', 'Mapato') }}</th><th class="text-end">{{ t('Out', 'Matumizi') }}</th><th class="text-end">{{ t('Closing', 'Kufunga') }}</th></tr></thead><tbody><tr v-for="f in [...s.funds.filter((x) => x.opening || x.in || x.out), { name_sw: 'Jumla', name_en: 'Total', opening: s.opening, in: s.income, out: s.spent, closing: s.closing, sum: true }]" :key="f.name_sw" :class="{ sum: f.sum }"><td :data-label="t('Fund', 'Mfuko')"><b>{{ tr(f) }}</b></td><td class="amt num" :data-label="t('Opening', 'Kuanzia')">{{ signed(f.opening) }}</td><td class="amt num" :data-label="t('In', 'Mapato')">{{ signed(f.in) }}</td><td class="amt num" :data-label="t('Out', 'Matumizi')">{{ signed(f.out) }}</td><td class="amt num fw-bold" :data-label="t('Closing', 'Kufunga')">{{ signed(f.closing) }}</td></tr></tbody></table>

            <div class="small text-secondary"><p class="mb-1">{{ t('Counts confirmed contributions and paid expenses only.', 'Inahesabu michango iliyothibitishwa na matumizi yaliyolipwa tu.') }}</p><p v-if="s.waiting.count" class="mb-1">{{ t('Not included: contributions waiting to be confirmed,', 'Haijajumuishwa: michango inayosubiri kuthibitishwa,') }} {{ s.waiting.count }} (TZS {{ signed(s.waiting.amount) }}).</p><p v-if="s.unpaid.count && !s.finished" class="mb-1">{{ t('Approved but not yet paid today:', 'Yaliyoidhinishwa lakini hayajalipwa leo:') }} {{ s.unpaid.count }} (TZS {{ signed(s.unpaid.amount) }}).</p></div>
            <div class="row signs"><div class="col-6"><span></span>{{ t('Prepared by (Treasurer)', 'Imeandaliwa na (Mhazini)') }}</div><div class="col-6"><span></span>{{ t('Approved by', 'Imeidhinishwa na') }}</div></div>
            <p class="small text-secondary mb-0 mt-3">{{ t('Made on', 'Imetolewa') }} {{ date(s.made_on) }}, {{ me.name }}</p>
        </div></article>
    </div>
</template>

<style scoped>
.paper header { border-bottom: 3px solid var(--k-gold); } .paper h2 { font-size: 1.6rem; } .paper thead th { background: var(--k-teal); color: var(--k-cream); print-color-adjust: exact; -webkit-print-color-adjust: exact; } .paper tfoot th { border-top: 2px solid var(--k-teal); } .paper .result th { background: #fbeac4; print-color-adjust: exact; -webkit-print-color-adjust: exact; } .paper .table { margin-bottom: 1.6rem; --bs-table-bg: transparent; } .paper .sum td { border-top: 2px solid var(--k-teal); font-weight: 700; } @media (min-width: 641px) { .amt { text-align: right; } }
.signs { margin-top: 3.5rem; } .signs span { display: block; border-top: 1px solid var(--k-deep); margin-bottom: .3rem; max-width: 260px; }
@media (max-width: 575px) { .paper .table { font-size: .95rem; } .paper .table td, .paper .table th { padding: .45rem .35rem; } }
@media print { .paper { border: 0; break-inside: auto; } .keep, .signs, tr { break-inside: avoid; } }
</style>

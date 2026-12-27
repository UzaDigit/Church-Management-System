<script setup>
import { computed } from 'vue';
import { word } from '../labels';
import { locale, t, tr } from '../i18n';
import { MONEY, moneyRows, signed } from '../charts';
import ColumnChart from './ColumnChart.vue';
// s comes from app/Services/FinancialStatement.php; also used inside the KDTC report
const props = defineProps({ s: Object });
const words = computed(() => { const d = props.s.income - props.s.spent; const big = [...props.s.projects].sort((a, b) => b.out - a.out)[0]; const m = (n) => `TZS ${Math.abs(n).toLocaleString('en-US')}`; if (!props.s.income && !props.s.spent) return t('No money was recorded in this period.', 'Hakuna fedha zilizorekodiwa kipindi hiki.');
    return locale.lang === 'sw' ? `KDTC ilipokea ${m(props.s.income)} na kutumia ${m(props.s.spent)}, hivyo kuna ${d >= 0 ? 'ziada' : 'upungufu'} wa ${m(d)}.${big?.out ? ` Matumizi makubwa yalikuwa ${tr(big)} (${m(big.out)}).` : ''}`.replace('ziada wa', 'ziada ya') : `KDTC received ${m(props.s.income)} and spent ${m(props.s.spent)}, ${d >= 0 ? 'a surplus' : 'a shortfall'} of ${m(d)}.${big?.out ? ` The largest spending was ${tr(big)} (${m(big.out)}).` : ''}`; });
</script>

<template>
    <div>
            <p class="fs-5">{{ words }}</p>
            <div class="kpis mb-4"><div><b class="num">{{ signed(s.opening) }}</b><span>{{ t('Opening balance', 'Salio la kuanzia') }}</span></div><div><b class="num">{{ signed(s.income) }}</b><span>{{ t('Income', 'Mapato') }}</span></div><div><b class="num">{{ signed(s.spent) }}</b><span>{{ t('Expenses', 'Matumizi') }}</span></div><div><b class="num">{{ signed(s.closing) }}</b><span>{{ t('Closing balance', 'Salio la kufunga') }}</span></div></div>
            <p class="small text-secondary">{{ t('All amounts in Tanzanian shillings (TZS).', 'Kiasi chote ni kwa shilingi za Tanzania (TZS).') }}</p>

            <table class="table"><thead><tr><th>{{ t('Income', 'Mapato') }}</th><th class="text-end">{{ t('This period', 'Kipindi hiki') }}</th><th class="text-end">{{ t('Previous', 'Kilichopita') }}</th></tr></thead>
                <tbody><tr v-for="f in s.funds.filter((x) => x.in || x.in_before)" :key="f.name_sw"><td>{{ tr(f) }}</td><td class="text-end num">{{ signed(f.in) }}</td><td class="text-end num text-secondary">{{ signed(f.in_before) }}</td></tr><tr v-if="!s.income && !s.income_before"><td colspan="3" class="text-secondary">{{ t('None', 'Hakuna') }}</td></tr></tbody>
                <tfoot><tr><th>{{ t('Total income', 'Jumla ya mapato') }}</th><th class="text-end num">{{ signed(s.income) }}</th><th class="text-end num">{{ signed(s.income_before) }}</th></tr></tfoot></table>
            <table class="table"><thead><tr><th>{{ t('Expenses by project', 'Matumizi kwa mradi') }}</th><th class="text-end">{{ t('This period', 'Kipindi hiki') }}</th><th class="text-end">{{ t('Previous', 'Kilichopita') }}</th></tr></thead>
                <tbody><tr v-for="p in s.projects" :key="p.name_sw"><td>{{ tr(p) }} <span class="small text-secondary">{{ word('natures', p.nature) }}</span></td><td class="text-end num">{{ signed(p.out) }}</td><td class="text-end num text-secondary">{{ signed(p.out_before) }}</td></tr><tr v-if="!s.projects.length"><td colspan="3" class="text-secondary">{{ t('None', 'Hakuna') }}</td></tr></tbody>
                <tfoot><tr><th>{{ t('Total expenses', 'Jumla ya matumizi') }}</th><th class="text-end num">{{ signed(s.spent) }}</th><th class="text-end num">{{ signed(s.spent_before) }}</th></tr><tr class="result"><th>{{ s.income >= s.spent ? t('Surplus', 'Ziada') : t('Shortfall', 'Upungufu') }}</th><th class="text-end num">{{ signed(s.income - s.spent) }}</th><th class="text-end num">{{ signed(s.income_before - s.spent_before) }}</th></tr></tfoot></table>

            <section v-if="s.months.length > 1" class="mb-4 keep"><h3 class="h5 mb-3">{{ t('Month by month', 'Mwezi kwa mwezi') }}</h3><ColumnChart :rows="moneyRows(s.months)" :series="MONEY()" /></section>

            <h3 class="h5">{{ t('Movement of each fund', 'Mwenendo wa kila mfuko') }}</h3>
            <table class="table stack"><thead><tr><th>{{ t('Fund', 'Mfuko') }}</th><th class="text-end">{{ t('Opening', 'Kuanzia') }}</th><th class="text-end">{{ t('In', 'Mapato') }}</th><th class="text-end">{{ t('Out', 'Matumizi') }}</th><th class="text-end">{{ t('Closing', 'Kufunga') }}</th></tr></thead><tbody><tr v-for="f in [...s.funds.filter((x) => x.opening || x.in || x.out), { name_sw: 'Jumla', name_en: 'Total', opening: s.opening, in: s.income, out: s.spent, closing: s.closing, sum: true }]" :key="f.name_sw" :class="{ sum: f.sum }"><td :data-label="t('Fund', 'Mfuko')"><b>{{ tr(f) }}</b></td><td class="amt num" :data-label="t('Opening', 'Kuanzia')">{{ signed(f.opening) }}</td><td class="amt num" :data-label="t('In', 'Mapato')">{{ signed(f.in) }}</td><td class="amt num" :data-label="t('Out', 'Matumizi')">{{ signed(f.out) }}</td><td class="amt num fw-bold" :data-label="t('Closing', 'Kufunga')">{{ signed(f.closing) }}</td></tr></tbody></table>

            <template v-if="s.accounts?.length"><h3 class="h5">{{ t('Where the money is kept', 'Fedha zilipo') }}</h3><table class="table stack"><thead><tr><th>{{ t('Account', 'Akaunti') }}</th><th class="text-end">{{ t('Opening', 'Kuanzia') }}</th><th class="text-end">{{ t('In', 'Zilizoingia') }}</th><th class="text-end">{{ t('Out', 'Zilizotoka') }}</th><th class="text-end">{{ t('Moved', 'Uhamisho') }}</th><th class="text-end">{{ t('Closing', 'Kufunga') }}</th></tr></thead><tbody><tr v-for="a in [...s.accounts, { name: t('Total', 'Jumla'), sum: true, ...Object.fromEntries(['opening', 'in', 'out', 'moved', 'closing'].map((k) => [k, s.accounts.reduce((n, x) => n + x[k], 0)])) }]" :key="a.id ?? 'sum'" :class="{ sum: a.sum }"><td :data-label="t('Account', 'Akaunti')"><b>{{ a.name }}</b></td><td class="amt num" :data-label="t('Opening', 'Kuanzia')">{{ signed(a.opening) }}</td><td class="amt num" :data-label="t('In', 'Zilizoingia')">{{ signed(a.in) }}</td><td class="amt num" :data-label="t('Out', 'Zilizotoka')">{{ signed(a.out) }}</td><td class="amt num" :data-label="t('Moved', 'Uhamisho')">{{ signed(a.moved) }}</td><td class="amt num fw-bold" :data-label="t('Closing', 'Kufunga')">{{ signed(a.closing) }}</td></tr></tbody></table></template>
            <div class="small text-secondary"><p class="mb-1">{{ t('Counts confirmed contributions and paid expenses only.', 'Inahesabu michango iliyothibitishwa na matumizi yaliyolipwa tu.') }}</p><p v-if="s.waiting.count" class="mb-1">{{ t('Not included: contributions waiting to be confirmed,', 'Haijajumuishwa: michango inayosubiri kuthibitishwa,') }} {{ s.waiting.count }} (TZS {{ signed(s.waiting.amount) }}).</p><p v-if="s.unpaid.count && !s.finished" class="mb-1">{{ t('Approved but not yet paid today:', 'Yaliyoidhinishwa lakini hayajalipwa leo:') }} {{ s.unpaid.count }} (TZS {{ signed(s.unpaid.amount) }}).</p></div>
    </div>
</template>

<style scoped>
thead th { background: var(--k-teal); color: var(--k-cream); print-color-adjust: exact; -webkit-print-color-adjust: exact; } tfoot th { border-top: 2px solid var(--t-act); } .result th { background: var(--c-note); print-color-adjust: exact; -webkit-print-color-adjust: exact; } .table { margin-bottom: 1.6rem; --bs-table-bg: transparent; } .sum td { border-top: 2px solid var(--t-act); font-weight: 700; }
@media (min-width: 641px) { .amt { text-align: right; } }
@media (max-width: 575px) { .table { font-size: .95rem; } .table td, .table th { padding: .45rem .35rem; } }
@media print { .keep, tr { break-inside: avoid; } }
</style>

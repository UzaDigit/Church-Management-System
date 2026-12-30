<script setup>
import { computed } from 'vue';
import { word } from '../labels';
import { locale, t, tr } from '../i18n';
import { MONEY, moneyRows, signed } from '../charts';
import ColumnChart from './ColumnChart.vue';
import KpiBox from './KpiBox.vue';
import SeeNumber from './SeeNumber.vue';
import { src } from '../source';
// s comes from app/Services/FinancialStatement.php; also used inside the KDTC report
const props = defineProps({ s: Object });
// The records behind each figure, for those who see the money.
const S = (kind, by) => src(kind, by, props.s.from, props.s.to); const B = (kind, by) => src(kind, by, props.s.before?.[0], props.s.before?.[1]); const at = (day, by) => src('balance', by, '2000-01-01', day); const eve = computed(() => { const x = new Date(`${props.s.from}T12:00:00Z`); x.setUTCDate(x.getUTCDate() - 1); return x.toISOString().slice(0, 10); });
// A month that is only partly inside the chosen dates counts only those days.
const span = (m) => { const a = `${m}-01`; const b = new Date(Date.UTC(+m.slice(0, 4), +m.slice(5, 7), 0)).toISOString().slice(0, 10); return [a < props.s.from ? props.s.from : a, b > props.s.to ? props.s.to : b]; };
const flows = computed(() => MONEY().map((x, k) => ({ ...x, src: (i) => src(k ? 'spent' : 'income', {}, ...span(props.s.months[i].month)) })));
const words = computed(() => { const d = props.s.income - props.s.spent; const big = [...props.s.projects].sort((a, b) => b.out - a.out)[0]; const m = (n) => `TZS ${Math.abs(n).toLocaleString('en-US')}`; if (!props.s.income && !props.s.spent) return t('No money was recorded in this period.', 'Hakuna fedha zilizorekodiwa kipindi hiki.');
    return locale.lang === 'sw' ? `KDTC ilipokea ${m(props.s.income)} na kutumia ${m(props.s.spent)}, hivyo kuna ${d >= 0 ? 'ziada' : 'upungufu'} wa ${m(d)}.${big?.out ? ` Matumizi makubwa yalikuwa ${tr(big)} (${m(big.out)}).` : ''}`.replace('ziada wa', 'ziada ya') : `KDTC received ${m(props.s.income)} and spent ${m(props.s.spent)}, ${d >= 0 ? 'a surplus' : 'a shortfall'} of ${m(d)}.${big?.out ? ` The largest spending was ${tr(big)} (${m(big.out)}).` : ''}`; });
</script>

<template>
    <div>
            <p class="fs-5">{{ words }}</p>
            <div class="kpis mb-4"><KpiBox :value="signed(s.opening)" :label="t('Opening balance', 'Salio la kuanzia')" :src="at(eve)" /><KpiBox :value="signed(s.income)" :label="t('Income', 'Mapato')" :src="S('income')" /><KpiBox :value="signed(s.spent)" :label="t('Expenses', 'Matumizi')" :src="S('spent')" /><KpiBox :value="signed(s.closing)" :label="t('Closing balance', 'Salio la kufunga')" :src="at(s.to)" /></div>
            <p class="small text-secondary">{{ t('All amounts in Tanzanian shillings (TZS).', 'Kiasi chote ni kwa shilingi za Tanzania (TZS).') }}</p>

            <table class="table"><thead><tr><th>{{ t('Income', 'Mapato') }}</th><th class="text-end">{{ t('This period', 'Kipindi hiki') }}</th><th class="text-end">{{ t('Previous', 'Kilichopita') }}</th></tr></thead>
                <tbody><tr v-for="f in s.funds.filter((x) => x.in || x.in_before)" :key="f.name_sw"><td>{{ tr(f) }}</td><td class="text-end num"><SeeNumber :value="signed(f.in)" :src="f.in ? S('income', { fund: f.id }) : null" :title="tr(f)" /></td><td class="text-end num text-secondary"><SeeNumber :value="signed(f.in_before)" :src="f.in_before ? B('income', { fund: f.id }) : null" :title="tr(f)" /></td></tr><tr v-if="!s.income && !s.income_before"><td colspan="3" class="text-secondary">{{ t('None', 'Hakuna') }}</td></tr></tbody>
                <tfoot><tr><th>{{ t('Total income', 'Jumla ya mapato') }}</th><th class="text-end num">{{ signed(s.income) }}</th><th class="text-end num">{{ signed(s.income_before) }}</th></tr></tfoot></table>
            <table class="table"><thead><tr><th>{{ t('Expenses by project', 'Matumizi kwa mradi') }}</th><th class="text-end">{{ t('This period', 'Kipindi hiki') }}</th><th class="text-end">{{ t('Previous', 'Kilichopita') }}</th></tr></thead>
                <tbody><tr v-for="p in s.projects" :key="p.name_sw"><td>{{ tr(p) }} <span class="small text-secondary">{{ word('natures', p.nature) }}</span></td><td class="text-end num"><SeeNumber :value="signed(p.out)" :src="p.out ? S('spent', { project: p.id ?? 'none' }) : null" :title="tr(p)" /></td><td class="text-end num text-secondary"><SeeNumber :value="signed(p.out_before)" :src="p.out_before ? B('spent', { project: p.id ?? 'none' }) : null" :title="tr(p)" /></td></tr><tr v-if="!s.projects.length"><td colspan="3" class="text-secondary">{{ t('None', 'Hakuna') }}</td></tr></tbody>
                <tfoot><tr><th>{{ t('Total expenses', 'Jumla ya matumizi') }}</th><th class="text-end num">{{ signed(s.spent) }}</th><th class="text-end num">{{ signed(s.spent_before) }}</th></tr><tr class="result"><th>{{ s.income >= s.spent ? t('Surplus', 'Ziada') : t('Shortfall', 'Upungufu') }}</th><th class="text-end num">{{ signed(s.income - s.spent) }}</th><th class="text-end num">{{ signed(s.income_before - s.spent_before) }}</th></tr></tfoot></table>

            <section v-if="s.months.length > 1" class="mb-4 keep"><h3 class="h5 mb-3">{{ t('Month by month', 'Mwezi kwa mwezi') }}</h3><ColumnChart :rows="moneyRows(s.months)" :series="flows" /></section>

            <h3 class="h5">{{ t('Movement of each fund', 'Mwenendo wa kila mfuko') }}</h3>
            <table class="table stack"><thead><tr><th>{{ t('Fund', 'Mfuko') }}</th><th class="text-end">{{ t('Opening', 'Kuanzia') }}</th><th class="text-end">{{ t('In', 'Mapato') }}</th><th class="text-end">{{ t('Out', 'Matumizi') }}</th><th class="text-end">{{ t('Closing', 'Kufunga') }}</th></tr></thead><tbody><tr v-for="f in [...s.funds.filter((x) => x.opening || x.in || x.out), { name_sw: 'Jumla', name_en: 'Total', opening: s.opening, in: s.income, out: s.spent, closing: s.closing, sum: true }]" :key="f.name_sw" :class="{ sum: f.sum }"><td :data-label="t('Fund', 'Mfuko')"><b>{{ tr(f) }}</b></td><td class="amt num" :data-label="t('Opening', 'Kuanzia')"><SeeNumber :value="signed(f.opening)" :src="f.opening ? at(eve, f.sum ? {} : { fund: f.id }) : null" :title="tr(f)" /></td><td class="amt num" :data-label="t('In', 'Mapato')"><SeeNumber :value="signed(f.in)" :src="f.in ? S('income', f.sum ? {} : { fund: f.id }) : null" :title="tr(f)" /></td><td class="amt num" :data-label="t('Out', 'Matumizi')"><SeeNumber :value="signed(f.out)" :src="f.out ? S('spent', f.sum ? {} : { fund: f.id }) : null" :title="tr(f)" /></td><td class="amt num fw-bold" :data-label="t('Closing', 'Kufunga')"><SeeNumber :value="signed(f.closing)" :src="f.closing ? at(s.to, f.sum ? {} : { fund: f.id }) : null" :title="tr(f)" /></td></tr></tbody></table>

            <template v-if="s.accounts?.length"><h3 class="h5">{{ t('Where the money is kept', 'Fedha zilipo') }}</h3><table class="table stack"><thead><tr><th>{{ t('Account', 'Akaunti') }}</th><th class="text-end">{{ t('Opening', 'Kuanzia') }}</th><th class="text-end">{{ t('In', 'Zilizoingia') }}</th><th class="text-end">{{ t('Out', 'Zilizotoka') }}</th><th class="text-end">{{ t('Moved, loans', 'Uhamisho, mikopo') }}</th><th class="text-end">{{ t('Closing', 'Kufunga') }}</th></tr></thead><tbody><tr v-for="a in [...s.accounts, { name: t('Total', 'Jumla'), sum: true, ...Object.fromEntries(['opening', 'in', 'out', 'moved', 'closing'].map((k) => [k, s.accounts.reduce((n, x) => n + x[k], 0)])) }]" :key="a.id ?? 'sum'" :class="{ sum: a.sum }"><td :data-label="t('Account', 'Akaunti')"><b>{{ a.name }}</b></td><td class="amt num" :data-label="t('Opening', 'Kuanzia')">{{ signed(a.opening) }}</td><td class="amt num" :data-label="t('In', 'Zilizoingia')">{{ signed(a.in) }}</td><td class="amt num" :data-label="t('Out', 'Zilizotoka')">{{ signed(a.out) }}</td><td class="amt num" :data-label="t('Moved', 'Uhamisho')">{{ signed(a.moved) }}</td><td class="amt num fw-bold" :data-label="t('Closing', 'Kufunga')">{{ signed(a.closing) }}</td></tr></tbody></table></template>
            <div class="small text-secondary"><p class="mb-1">{{ t('Counts confirmed contributions and paid expenses only.', 'Inahesabu michango iliyothibitishwa na matumizi yaliyolipwa tu.') }}</p><p v-if="s.waiting.count" class="mb-1">{{ t('Not included: contributions waiting to be confirmed,', 'Haijajumuishwa: michango inayosubiri kuthibitishwa,') }} {{ s.waiting.count }} (TZS <SeeNumber :value="signed(s.waiting.amount)" :src="S('waiting')" :title="t('Waiting to be confirmed', 'Inasubiri kuthibitishwa')" />).</p><p v-if="s.unpaid.count && !s.finished" class="mb-1">{{ t('Approved but not yet paid today:', 'Yaliyoidhinishwa lakini hayajalipwa leo:') }} {{ s.unpaid.count }} (TZS <SeeNumber :value="signed(s.unpaid.amount)" :src="S('unpaid')" :title="t('Approved, not yet paid', 'Yaliyoidhinishwa, hayajalipwa')" />).</p></div>
    </div>
</template>

<style scoped>
thead th { background: var(--k-teal); color: var(--k-cream); print-color-adjust: exact; -webkit-print-color-adjust: exact; } tfoot th { border-top: 2px solid var(--t-act); } .result th { background: var(--c-note); print-color-adjust: exact; -webkit-print-color-adjust: exact; } .table { margin-bottom: 1.6rem; --bs-table-bg: transparent; } .sum td { border-top: 2px solid var(--t-act); font-weight: 700; }
@media (min-width: 641px) { .amt { text-align: right; } }
@media (max-width: 575px) { .table { font-size: .95rem; } .table td, .table th { padding: .45rem .35rem; } }
@media print { .keep, tr { break-inside: avoid; } }
</style>

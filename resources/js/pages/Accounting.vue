<script setup>
import { computed, ref, watch } from 'vue';
import { act, can, me, store, usePage } from '../store';
import { choices } from '../labels';
import { asQuery, inWords, useDates } from '../dates';
import { date, locale, money, t } from '../i18n';
import { signed } from '../charts';
import { periodName, printAs } from '../period';
import BooksTable from '../components/BooksTable.vue';
import Debts from '../components/Debts.vue';
import PartTabs from '../components/PartTabs.vue';
/** Income statement, cash flow and balance sheet, made from what is already recorded (App\Services\Accounting). */
const dates = useDates(); const query = computed(() => asQuery(dates.value));
const page = usePage(() => `accounting?${query.value}`, null); watch(query, () => page.reload());
const a = computed(() => page.data); const part = ref('income');
const NAMES = () => ({ income: t('Income statement', 'Taarifa ya mapato na matumizi'), cash: t('Cash flow statement', 'Taarifa ya mtiririko wa fedha'), balance: t('Balance sheet', 'Mizania') });
const PARTS = () => [['income', t('Income statement', 'Mapato na matumizi')], ['cash', t('Cash flow', 'Mtiririko wa fedha')], ['balance', t('Balance sheet', 'Mizania')], ['debts', t('Debts', 'Madeni')]];
const title = computed(() => (a.value.type === 'dates' ? inWords(a.value) : periodName(a.value.type, a.value.year, a.value.number)));
const flow = computed(() => [t('This period', 'Kipindi hiki'), ...(a.value.before ? [t('Previous', 'Kilichopita')] : [])]);
const days = computed(() => [date(a.value.end), ...(a.value.before ? [date(a.value.start)] : [])]);
const spans = computed(() => [[a.value.from, a.value.end], a.value.before]);
const sort = async (e, kind) => { if (kind && await act('PUT', `expenses/${e.id}/kind`, { category: kind })) page.reload(); };
</script>

<template>
    <div class="d-grid gap-4 whole">
        <div class="d-flex flex-wrap justify-content-between gap-2 d-print-none"><h1>{{ t('Accounting', 'Uhasibu') }}</h1><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="!a" @click="printAs(`KDTC ${t('accounting', 'uhasibu')} ${title}`)">{{ t('PDF or print', 'PDF au chapisha') }}</button><a class="btn btn-outline-primary" :href="`/export/accounting.docx?${query}&lang=${locale.lang}`">Word</a><a class="btn btn-outline-primary" :href="`/export/accounting.xlsx?${query}&lang=${locale.lang}`">Excel</a></div></div>
        <DateRange v-if="part !== 'debts'" v-model="dates" /><p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="a">
            <div v-if="part !== 'debts'" class="kpis d-print-none"><div><b class="num">{{ signed(a.sums.surplus) }}</b><span>{{ a.sums.surplus >= 0 ? t('Surplus of the period', 'Ziada ya kipindi') : t('Shortfall of the period', 'Upungufu wa kipindi') }}</span></div><div><b class="num">{{ signed(a.sums.cash) }}</b><span>{{ t('Cash at the end', 'Fedha mwishoni') }}</span></div><div><b class="num">{{ signed(a.sums.net) }}</b><span>{{ t('Net assets', 'Mali halisi') }}</span></div></div>
            <PartTabs v-model="part" class="d-print-none" :parts="PARTS()" :label="t('Statements', 'Taarifa')" />
            <article v-for="(name, k) in NAMES()" :key="k" class="card sheet" :class="{ on: part === k }"><div class="card-body p-3 p-lg-4"><header><img src="/logo.png" alt="" width="60" height="60"><div><b>Kingdom Discipleship Training Centre</b><h2>{{ name }}</h2><span>{{ k === 'balance' ? t('On ', 'Tarehe ') + date(a.end) : title }}</span></div></header>
                <p v-if="!a.finished && dates.from" class="small mb-2">{{ t('This period is not over. Figures are up to ', 'Kipindi hiki hakijaisha. Takwimu ni hadi ') }}{{ date(a.end) }}.</p>
                <BooksTable :rows="a[k]" :columns="k === 'balance' ? days : flow" :spans="k === 'balance' ? null : spans" />
                <p v-if="k === 'balance'" class="agree" :class="{ bad: !a.agrees }">{{ a.agrees ? t('✓ It balances: what KDTC has equals its debts and net assets.', '✓ Mizania inalingana: mali zote ni sawa na madeni pamoja na mali halisi.') : t('The two sides do not agree. Tell the system administrator.', 'Pande mbili hazilingani. Mjulishe msimamizi wa mfumo.') }}</p>
                <ul class="notes"><li v-for="n in a.notes" :key="n.en">{{ t(n.en, n.sw) }}</li></ul>
                <div class="row signs d-none d-print-flex"><div class="col-6"><span></span>{{ t('Prepared by (Treasurer)', 'Imeandaliwa na (Mhazini)') }}</div><div class="col-6"><span></span>{{ t('Approved by', 'Imeidhinishwa na') }}</div></div><p class="d-none d-print-block small mt-2 mb-0">{{ t('Made on', 'Imetolewa') }} {{ date(a.made_on) }}, {{ me.name }}</p></div></article>
            <section v-if="part === 'income' && a.unsorted.length && can.finance" class="card d-print-none sort"><div class="card-body"><h2 class="card-title mb-1">{{ t('Choose the kind of these expenses', 'Weka aina ya matumizi haya') }} ({{ a.unsorted.length }})</h2><p class="mb-2">{{ t('They are counted already. The kind puts them on the right line; property goes to the balance sheet.', 'Tayari yamehesabiwa. Aina inayaweka kwenye mstari wake; mali iliyonunuliwa inaenda kwenye mizania.') }}</p>
                <div v-for="e in a.unsorted" :key="e.id" class="list-row"><div><b>{{ e.description }}</b><div class="small text-secondary">{{ date(e.paid_on) }}</div></div><b class="num">{{ money(e.amount) }}</b><select class="form-select" :aria-label="t('Kind: ', 'Aina: ') + e.description" :disabled="store.busy" @change="sort(e, $event.target.value)"><option value="">{{ t('Choose the kind', 'Chagua aina') }}</option><option v-for="o in choices('expense_kinds')" :key="o.value" :value="o.value">{{ o.label }}</option></select></div></div></section>
            <Debts v-if="part === 'debts'" class="d-print-none" :rows="a.debts" @changed="page.reload()" />
            <p v-if="part === 'balance'" class="d-print-none mb-0">{{ t('Property comes from the list of', 'Mali zinatoka kwenye orodha ya') }} <RouterLink :to="{ name: 'assets' }">{{ t('Property', 'Mali za KDTC') }}</RouterLink>, {{ t('money from', 'fedha kutoka') }} <RouterLink :to="{ name: 'accounts' }">{{ t('Accounts', 'Akaunti') }}</RouterLink>.</p>
        </template>
    </div>
</template>

<style scoped>
.whole { grid-template-columns: minmax(0, 1fr); } .sheet { display: none; } .sheet.on { display: block; } header { display: flex; align-items: center; gap: .9rem; padding-bottom: .9rem; margin-bottom: 1rem; border-bottom: 3px solid var(--k-gold); line-height: 1.25; } header h2 { font-size: 1.5rem; margin: 0; } header span { color: var(--t-dim); }
.agree { margin: 1rem 0 0; font-weight: 700; color: var(--t-act); } .agree.bad { color: var(--t-bad); } .notes { margin: 1rem 0 0; padding-left: 1.1rem; font-size: .95rem; color: var(--t-dim); } .signs { margin-top: 3.5rem; } .signs span { display: block; border-top: 1px solid; margin-bottom: .3rem; max-width: 260px; } .sort select { width: auto; max-width: 100%; }
@media print { .sheet { display: block; border: 0; font-size: 10.5pt; } .sheet > .card-body { padding: 0 !important; } .notes { margin-top: .6rem; font-size: 8.5pt; } .signs { margin-top: 2.2rem; } .agree { margin-top: .6rem; } .sheet + .sheet { break-before: page; } }
</style>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PartTabs from '../components/PartTabs.vue';
import { act, ask, can, fund, say, store, useForm } from '../store';
import { asQuery, useDates } from '../dates';
import { date, locale, money, t, tr } from '../i18n';
import ContributionForm from '../components/ContributionForm.vue';
import MoreMenu from '../components/MoreMenu.vue';
import AccountField from '../components/AccountField.vue';
import DeclineBox from '../components/DeclineBox.vue';
import Pledges from '../components/Pledges.vue';
import Receipt from '../components/Receipt.vue';
const recording = ref(!!useRoute().query.new && can.value.finance); const part = ref('list'); const receipt = ref(null);
const dates = useDates(); const list = reactive({ rows: [], more: false, page: 1, total: 0, sum: 0, fund: '', q: '' });
const total = (k) => store.state.funds.reduce((s, f) => s + (f[k] ?? 0), 0);
let last = 0;
async function read(page = 1) {
    const mine = ++last;
    const r = await fetch(`/api/contributions?${new URLSearchParams({ page, fund: list.fund, q: list.q, from: dates.value.from, to: dates.value.to })}`, { headers: { Accept: 'application/json', 'X-Locale': locale.lang } }).catch(() => null);
    if (mine !== last) return;
    if (!r?.ok) return say(t('Could not load the list.', 'Orodha haijapakiwa.'));
    const data = await r.json();
    list.rows = page === 1 ? data.rows : [...list.rows, ...data.rows]; list.more = data.more; list.total = data.total; list.sum = data.sum; list.page = page;
}
onMounted(read);
let wait; watch(() => [list.fund, list.q, dates.value], () => { clearTimeout(wait); wait = setTimeout(() => read(), 250); });
const change = async (id, what) => { if (await act('POST', `contributions/${id}/${what}`)) read(); };
const voided = async (c) => { if (await ask(t('Void this contribution? It stays on record.', 'Ubatilishe mchango huu? Utabaki kwenye kumbukumbu.'))) change(c.id, 'void'); };
const withdraw = async (c) => { if (await ask(t(`Remove your waiting contribution of ${money(c.amount)}? It was not counted yet.`, `Uondoe mchango wako wa ${money(c.amount)} unaosubiri? Bado haujahesabiwa.`))) change(c.id, 'withdraw'); };
// Confirming asks which account received the money; without accounts there is nothing to ask.
const accounts = computed(() => (store.state.accounts ?? []).filter((a) => a.is_open)); const account = (id) => store.state.accounts?.find((a) => a.id === id)?.name;
const checking = ref(null); const declining = ref(null); const check = useForm({ account_id: null, method: null });
const confirm = (c) => { if (!accounts.value.some((a) => a.method !== 'Cash')) return change(c.id, 'confirm'); check.reset({ account_id: c.account_id, method: c.method === 'Cash' ? 'Cash' : null }); checking.value = c; };
const confirmed = async () => { if (await check.send('POST', `contributions/${checking.value.id}/confirm`)) { checking.value = null; read(); } };
const pending = computed(() => store.state.pending_contributions);
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('All contributions', 'Michango yote') }}</h1><div class="d-flex flex-wrap gap-2"><button v-if="can.finance" class="btn btn-primary" @click="recording = true">{{ t('Record contribution', 'Rekodi mchango') }}</button><a class="btn btn-outline-primary" :href="`/export/contributions.csv?${asQuery(dates)}`">{{ t('Download for Excel', 'Pakua kwa Excel') }}</a></div></div>
        <div v-if="pending.length" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Check against payment records, then confirm', 'Linganisha na kumbukumbu za malipo, kisha thibitisha') }}</h2><div v-for="c in pending" :key="c.id" class="list-row"><div><b>{{ c.payer }}</b> · {{ tr(fund(c.fund_id)) }}<span v-if="c.purpose === 'calling'" class="badge b-wait ms-1">{{ t('Opens calling result', 'Kufungua wito') }}</span><div class="small text-secondary">{{ date(c.paid_on) }} · {{ account(c.account_id) ?? c.method }} {{ c.reference }}</div><div v-if="c.pledge" class="small"><b>{{ t('Payment for a pledge', 'Malipo ya ahadi') }}</b>: {{ t(`${money(c.pledge.paid)} of ${money(c.pledge.amount)} paid before this`, `${money(c.pledge.paid)} kati ya ${money(c.pledge.amount)} imelipwa kabla ya haya`) }}</div></div><b class="num">{{ money(c.amount) }}</b><div v-if="c.can_confirm" class="d-flex gap-2"><button class="btn btn-sm btn-primary" :disabled="store.busy" @click="confirm(c)">{{ t('Confirm', 'Thibitisha') }}</button><button class="btn btn-sm btn-outline-danger" :disabled="store.busy" @click="declining = c">{{ t('Decline', 'Kataa') }}</button></div><div v-else class="d-flex align-items-center gap-2"><StatusBadge status="pending" /><button v-if="c.mine" class="btn btn-sm btn-outline-danger" :disabled="store.busy" @click="withdraw(c)">{{ t('Remove', 'Ondoa') }}</button></div><p v-if="c.mine" class="small text-secondary w-100 mb-0">{{ t('This is your own contribution, so someone else must confirm it.', 'Huu ni mchango wako mwenyewe, kwa hiyo mtu mwingine lazima authibitishe.') }}</p></div></div></div>
        <PartTabs v-model="part" :parts="[['list', t('Contributions', 'Michango')], ['funds', t('Funds', 'Mifuko')], ['pledges', t('Pledges', 'Ahadi')]]" />
        <div v-if="part === 'funds'" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Funds', 'Mifuko') }} (TZS)</h2><table class="table mb-0"><thead><tr><th>{{ t('Fund', 'Mfuko') }}</th><th class="text-end">{{ t('Received', 'Mapato') }}</th><th class="text-end">{{ t('Balance', 'Salio') }}</th></tr></thead><tbody><tr v-for="f in store.state.funds" :key="f.id"><td>{{ tr(f) }}</td><td class="text-end num">{{ f.received.toLocaleString('en-US') }}</td><td class="text-end num fw-bold">{{ f.balance.toLocaleString('en-US') }}</td></tr></tbody><tfoot><tr class="fw-bold"><td>{{ t('Total', 'Jumla') }}</td><td class="text-end num">{{ total('received').toLocaleString('en-US') }}</td><td class="text-end num">{{ total('balance').toLocaleString('en-US') }}</td></tr></tfoot></table></div></div>
        <Pledges v-if="part === 'pledges'" all />
        <div v-if="part === 'list'" class="card"><div class="card-body"><div class="row g-3 mb-3"><div class="col-sm-6"><label class="form-label" for="cq">{{ t('Search', 'Tafuta') }}</label><input id="cq" v-model="list.q" type="search" class="form-control" :placeholder="t('Name, receipt or reference', 'Jina, risiti au muamala')"></div><div class="col-sm-6"><label class="form-label" for="cf">{{ t('Fund', 'Mfuko') }}</label><select id="cf" v-model="list.fund" class="form-select"><option value="">{{ t('All funds', 'Mifuko yote') }}</option><option v-for="f in store.state.funds" :key="f.id" :value="f.id">{{ tr(f) }}</option></select></div></div><DateRange v-model="dates" /><p class="my-3">{{ t(`${list.total} records. Confirmed: `, `Rekodi ${list.total}. Iliyothibitishwa: `) }}<b class="num">{{ money(list.sum) }}</b></p>
            <div v-for="c in list.rows" :key="c.id" class="list-row"><div><b>{{ c.payer }}</b> · {{ tr(fund(c.fund_id)) }}<span v-if="c.purpose === 'calling'" class="badge b-wait ms-1">{{ t('Opens calling result', 'Kufungua wito') }}</span><div class="small text-secondary">{{ date(c.paid_on) }} · {{ [account(c.account_id) ?? c.method, c.reference, c.receipt_no].filter(Boolean).join(' · ') }}</div></div><div class="tight sum"><b class="num">{{ money(c.amount) }}</b><MoreMenu v-if="c.status === 'confirmed'" :about="c.payer"><button type="button" @click="receipt = c">{{ t('Receipt', 'Risiti') }}</button><button v-if="can.finance" type="button" class="bad" @click="voided(c)">{{ t('Void', 'Batilisha') }}</button></MoreMenu><StatusBadge v-else :status="c.status" /></div></div>
            <p v-if="!list.rows.length" class="text-secondary mb-0">{{ t('No contributions found.', 'Hakuna michango iliyopatikana.') }}</p><button v-if="list.more" class="btn btn-outline-primary mt-3" @click="read(list.page + 1)">{{ t('Show more', 'Onyesha zaidi') }}</button></div></div>
        <AppModal v-if="checking" :title="t('Confirm', 'Thibitisha') + ' ' + money(checking.amount)" @close="checking = null"><form class="d-grid gap-3" @submit.prevent="confirmed"><p class="mb-0"><b>{{ checking.payer }}</b> · {{ tr(fund(checking.fund_id)) }}<br>{{ date(checking.paid_on) }} · {{ checking.method }} {{ checking.reference }}</p><AccountField :form="check" /><p class="small text-secondary mb-0">{{ t('Look at the statement of that account first. The receipt goes out when you confirm.', 'Angalia kwanza taarifa ya akaunti hiyo. Risiti itatoka ukithibitisha.') }}</p><p v-if="check.problem" class="text-danger mb-0">{{ check.problem }}</p><button class="btn btn-primary" :disabled="check.sending">{{ t('Confirm', 'Thibitisha') }}</button></form></AppModal>
        <DeclineBox v-if="declining" :url="`contributions/${declining.id}/reject`" @close="declining = null" @done="read()" />
        <ContributionForm v-if="recording" record @close="recording = false; read()" /><Receipt v-if="receipt" :row="receipt" @close="receipt = null" />
    </div>
</template>

<style scoped>.sum { display: flex; align-items: center; gap: .3rem; }</style>

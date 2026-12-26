<script setup>
import { computed, ref } from 'vue';
import { act, can, department, fund, me, store, useForm } from '../store';
import { date, money, t, tr } from '../i18n';
const isOpen = (e) => ['requested', 'approved'].includes(e.status);
const groups = computed(() => [{ title: t('Open requests', 'Maombi yaliyo wazi'), rows: store.state.expenses.filter(isOpen) }, { title: t('Closed', 'Yaliyokamilika'), rows: store.state.expenses.filter((e) => !isOpen(e)) }]);
const depts = computed(() => (can.value.admin ? store.state.departments : store.state.departments.filter((d) => d.id === me.value.department_id)));
const asking = ref(false); const declining = ref(null);
const form = useForm({ description: '', amount: '', fund_id: store.state.funds[0]?.id, department_id: me.value.department_id ?? depts.value[0]?.id });
const no = useForm({ reason: '' });
const send = async () => { if (await form.send('POST', 'expenses')) asking.value = false; };
const decline = async () => { if (await no.send('POST', `expenses/${declining.value.id}/reject`)) declining.value = null; };
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Expenses', 'Matumizi') }}</h1><div class="d-flex flex-wrap gap-2"><button v-if="depts.length" class="btn btn-primary" @click="form.reset(); asking = true">{{ t('Request money', 'Omba fedha') }}</button><a v-if="can.seeFinance" class="btn btn-outline-primary" href="/export/expenses.csv">{{ t('Download for Excel', 'Pakua kwa Excel') }}</a></div></div>
        <p class="text-secondary mb-0">{{ t('A department requests, the administrator approves, the treasurer pays. No one approves their own request.', 'Idara inaomba, msimamizi mkuu anaidhinisha, mhazini analipa. Hakuna anayeidhinisha ombi lake mwenyewe.') }}</p>
        <div v-for="g in groups" :key="g.title" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ g.title }}</h2><div v-for="e in g.rows" :key="e.id" class="list-row"><div><b>{{ e.description }}</b><div class="small text-secondary">{{ date(e.paid_on ?? e.requested_on) }} · {{ tr(department(e.department_id)) }} · {{ e.by }} · {{ t('from', 'kutoka') }} {{ tr(fund(e.fund_id)) }}</div><div v-if="e.reason" class="small text-danger">{{ e.reason }}</div></div><b class="num">{{ money(e.amount) }}</b><div class="d-flex flex-wrap gap-2 align-items-center"><StatusBadge :status="e.status" /><template v-if="e.can_approve"><button class="btn btn-sm btn-primary" :disabled="store.busy" @click="act('POST', `expenses/${e.id}/approve`)">{{ t('Approve', 'Idhinisha') }}</button><button class="btn btn-sm btn-outline-danger" @click="no.reset(); declining = e">{{ t('Decline', 'Kataa') }}</button></template><button v-if="e.can_pay" class="btn btn-sm btn-primary" :disabled="store.busy" @click="act('POST', `expenses/${e.id}/pay`)">{{ t('Mark paid', 'Imelipwa') }}</button></div></div><p v-if="!g.rows.length" class="text-secondary mb-0">{{ t('None.', 'Hakuna.') }}</p></div></div>
        <AppModal v-if="asking" :title="t('Request money', 'Omba fedha')" @close="asking = false"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="description" :form="form" :label="t('What is it for?', 'Ni kwa ajili ya nini?')" maxlength="190" required /><FormField name="amount" type="number" inputmode="numeric" min="100" step="1" :form="form" :label="t('Amount (TZS)', 'Kiasi (TZS)')" required /><FormField name="fund_id" :form="form" :label="t('From fund', 'Kutoka mfuko')" :options="store.state.funds.map((f) => ({ value: f.id, label: `${tr(f)} (${money(f.balance)})` }))" /><FormField name="department_id" :form="form" :label="t('Department', 'Idara')" :options="depts.map((d) => ({ value: d.id, label: tr(d) }))" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Send request', 'Tuma ombi') }}</button></form></AppModal>
        <AppModal v-if="declining" :title="t('Why is it declined?', 'Kwa nini imekataliwa?')" @close="declining = null"><form class="d-grid gap-3" @submit.prevent="decline"><FormField name="reason" :form="no" :label="t('Reason', 'Sababu')" maxlength="190" required /><p v-if="no.problem" class="text-danger mb-0">{{ no.problem }}</p><button class="btn btn-outline-danger" :disabled="no.sending">{{ t('Decline', 'Kataa') }}</button></form></AppModal>
    </div>
</template>

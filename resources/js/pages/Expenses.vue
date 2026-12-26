<script setup>
import { computed, ref } from 'vue';
import { act, can, department, fund, me, project, store, useForm } from '../store';
import { NATURES } from '../labels';
import { date, money, t, tr } from '../i18n';
const filter = ref(null);
const list = computed(() => store.state.expenses.filter((e) => !filter.value || e.project_id === filter.value));
const groups = computed(() => [
    { key: 'approve', title: t('Waiting for your approval', 'Yanasubiri idhini yako'), rows: list.value.filter((e) => e.can_approve) },
    { key: 'pay', title: t('Approved, waiting for you to pay', 'Yameidhinishwa, yanasubiri ulipe'), rows: list.value.filter((e) => e.can_pay) },
    { key: 'open', title: t('In progress', 'Yanayoendelea'), rows: list.value.filter((e) => ['requested', 'approved'].includes(e.status) && !e.can_approve && !e.can_pay) },
    { key: 'closed', title: t('Closed', 'Yaliyokamilika'), rows: list.value.filter((e) => ['paid', 'rejected'].includes(e.status)) }].filter((g) => g.rows.length || g.key === 'closed'));
const depts = computed(() => (can.value.admin ? store.state.departments : store.state.departments.filter((d) => d.id === me.value.department_id)));
const projects = computed(() => store.state.projects.filter((p) => p.is_open));
const asking = ref(false); const declining = ref(null); const paying = ref(null);
const form = useForm({ project_id: projects.value.find((p) => p.nature === 'operations')?.id ?? projects.value[0]?.id, description: '', amount: '', department_id: me.value.department_id ?? depts.value[0]?.id });
const chosen = computed(() => project(form.data.project_id));
const no = useForm({ reason: '' }); const pay = useForm({ fund_id: null });
const send = async () => { if (await form.send('POST', 'expenses')) asking.value = false; };
const decline = async () => { if (await no.send('POST', `expenses/${declining.value.id}/reject`)) declining.value = null; };
const startPay = (e) => { pay.reset({ fund_id: e.fund_id }); paying.value = e; };
const sendPay = async () => { if (await pay.send('POST', `expenses/${paying.value.id}/pay`)) paying.value = null; };
const waits = (e) => (e.status === 'approved' ? t('Waiting for the treasurer to pay', 'Inasubiri mhazini alipe') : e.waits_for.length ? t('Waiting for ', 'Inasubiri idhini ya ') + e.waits_for.join(t(' or ', ' au ')) : t('Waiting for an administrator', 'Inasubiri msimamizi mkuu'));
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Expenses', 'Matumizi') }}</h1><div class="d-flex flex-wrap gap-2"><button v-if="depts.length && projects.length" class="btn btn-primary" @click="form.reset(); asking = true">{{ t('Request money', 'Omba fedha') }}</button><a v-if="can.seeFinance" class="btn btn-outline-primary" href="/export/expenses.csv">{{ t('Download for Excel', 'Pakua kwa Excel') }}</a></div></div>
        <div><label class="form-label" for="pf">{{ t('Project', 'Mradi') }}</label><select id="pf" v-model="filter" class="form-select"><option :value="null">{{ t('All projects', 'Miradi yote') }}</option><option v-for="p in store.state.projects" :key="p.id" :value="p.id">{{ tr(p) }}</option></select></div>
        <div v-for="g in groups" :key="g.key" class="card" :class="{ 'border-2 border-warning': g.key === 'approve' || g.key === 'pay' }"><div class="card-body"><h2 class="card-title mb-3">{{ g.title }}<span v-if="g.key === 'approve' || g.key === 'pay'"> ({{ g.rows.length }})</span></h2>
            <div v-for="e in g.rows" :key="e.id" class="list-row"><div><b>{{ e.description }}</b> <span class="badge b-plain">{{ tr(project(e.project_id)) }}</span><div class="small text-secondary">{{ date(e.paid_on ?? e.requested_on) }} · {{ tr(department(e.department_id)) }} · {{ e.by }} · {{ t('from', 'kutoka') }} {{ tr(fund(e.fund_id)) }}</div><div v-if="g.key === 'open'" class="small fw-bold">{{ waits(e) }}</div><div v-if="e.can_approve && e.mine" class="small text-secondary">{{ t('This is your own request. You can approve it because no one else can yet; it is recorded that way.', 'Hili ni ombi lako mwenyewe. Unaweza kuliidhinisha kwa kuwa hakuna mwingine kwa sasa; litarekodiwa hivyo.') }}</div><div v-if="e.reason" class="small text-danger">{{ e.reason }}</div></div><b class="num">{{ money(e.amount) }}</b>
                <div class="d-flex flex-wrap gap-2 align-items-center"><template v-if="e.can_approve"><button class="btn btn-primary" :disabled="store.busy" @click="act('POST', `expenses/${e.id}/approve`)">{{ t('Approve', 'Idhinisha') }}</button><button class="btn btn-outline-danger" @click="no.reset(); declining = e">{{ t('Decline', 'Kataa') }}</button></template><button v-else-if="e.can_pay" class="btn btn-primary" @click="startPay(e)">{{ t('Pay', 'Lipa') }}</button><StatusBadge v-else :status="e.status" /></div></div>
            <p v-if="!g.rows.length" class="text-secondary mb-0">{{ t('None.', 'Hakuna.') }}</p></div></div>
        <AppModal v-if="asking" :title="t('Request money', 'Omba fedha')" @close="asking = false"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="project_id" :form="form" :label="t('Project', 'Mradi')" :options="projects.map((p) => ({ value: p.id, label: `${tr(p)} (${NATURES[p.nature]()})` }))" :hint="chosen ? t('Money comes from ', 'Fedha zinatoka ') + tr(fund(chosen.fund_id)) + ': ' + money(fund(chosen.fund_id).balance) : ''" required /><FormField name="description" :form="form" :label="t('What is it for?', 'Ni kwa ajili ya nini?')" maxlength="190" required /><FormField name="amount" type="number" inputmode="numeric" min="100" step="1" :form="form" :label="t('Amount (TZS)', 'Kiasi (TZS)')" required /><FormField name="department_id" :form="form" :label="t('Department', 'Idara')" :options="depts.map((d) => ({ value: d.id, label: tr(d) }))" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Send request', 'Tuma ombi') }}</button></form></AppModal>
        <AppModal v-if="paying" :title="t('Pay', 'Lipa') + ' ' + money(paying.amount)" @close="paying = null"><form class="d-grid gap-3" @submit.prevent="sendPay"><p class="mb-0">{{ paying.description }}</p><FormField name="fund_id" :form="pay" :label="t('Pay from fund', 'Lipa kutoka mfuko')" :options="store.state.funds.map((f) => ({ value: f.id, label: `${tr(f)} (${money(f.balance)})` }))" /><p class="small text-secondary mb-0">{{ t('Send the money first, then mark it here. The app does not move money.', 'Tuma fedha kwanza, kisha weka alama hapa. Mfumo hautumi fedha.') }}</p><p v-if="pay.problem" class="text-danger mb-0">{{ pay.problem }}</p><button class="btn btn-primary" :disabled="pay.sending">{{ t('Mark as paid', 'Weka kuwa imelipwa') }}</button></form></AppModal>
        <AppModal v-if="declining" :title="t('Why is it declined?', 'Kwa nini imekataliwa?')" @close="declining = null"><form class="d-grid gap-3" @submit.prevent="decline"><FormField name="reason" :form="no" :label="t('Reason', 'Sababu')" maxlength="190" required /><p v-if="no.problem" class="text-danger mb-0">{{ no.problem }}</p><button class="btn btn-outline-danger" :disabled="no.sending">{{ t('Decline', 'Kataa') }}</button></form></AppModal>
    </div>
</template>

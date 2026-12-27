<script setup>
import { computed } from 'vue';
import { fund, store, useForm } from '../store';
import { money, t, today, tr } from '../i18n';
import AccountField from './AccountField.vue';
// record = the treasurer enters money received directly; pledge = a payment for one's own pledge
const props = defineProps({ record: Boolean, pledge: Object });
const emit = defineEmits(['close']);
const open = store.state.funds.filter((f) => f.is_open);
const form = useForm({ fund_id: props.pledge?.fund_id ?? open[0]?.id, pledge_id: props.pledge?.id ?? null, amount: '', account_id: null, method: (props.record ? store.state.accounts?.some((a) => a.is_open && a.method !== 'Cash') : store.state.pay_to.length) ? null : props.record ? 'Cash' : 'M-Pesa', reference: '', paid_on: today(), user_id: null, payer_name: '', purpose: null });
const calling = computed({ get: () => form.data.purpose === 'calling', set: (v) => { form.data.purpose = v ? 'calling' : null; if (v && !(form.data.amount >= store.state.calling_amount)) form.data.amount = store.state.calling_amount; } });
const send = async () => { if (!form.data.user_id) form.data.purpose = null; if (await form.send('POST', props.record ? 'contributions/record' : 'contributions')) emit('close'); };
</script>

<template>
    <AppModal :title="record ? t('Record contribution', 'Rekodi mchango') : pledge ? t('Record a payment for my pledge', 'Rekodi malipo ya ahadi') : t('Contribute', 'Changia')" @close="emit('close')">
        <form class="d-grid gap-3" @submit.prevent="send">
            <template v-if="record">
                <FormField name="user_id" :form="form" :label="t('From', 'Kutoka kwa')" :empty="t('Guest or general offering', 'Mgeni au sadaka ya ibada')" :options="store.state.people.map((p) => ({ value: p.id, label: p.name }))" />
                <FormField v-if="!form.data.user_id" name="payer_name" :form="form" :label="t('Guest name or note', 'Jina la mgeni au maelezo')" required maxlength="120" />
                <div v-if="form.data.user_id && store.state.calling_amount" class="form-check"><input id="for-calling" v-model="calling" type="checkbox" class="form-check-input"><label for="for-calling" class="form-check-label">{{ t('This is the one-time gift that opens the calling result', 'Hii ni sadaka ya mara moja ya kufungua matokeo ya wito') }}</label><div v-if="form.errors.purpose" class="text-danger small">{{ form.errors.purpose }}</div></div>
            </template>
            <p v-else class="text-secondary mb-0">{{ t('Pay first, then record it here. The treasurer confirms it and your receipt appears.', 'Lipa kwanza, kisha rekodi hapa. Mhazini atathibitisha na risiti yako itaonekana.') }}</p>
            <div v-if="pledge" class="rounded-3 p-3" style="background: var(--c-soft)"><b>{{ tr(fund(pledge.fund_id)) }}</b><div>{{ t('Pledged', 'Uliahidi') }} <b class="num">{{ money(pledge.amount) }}</b>, {{ t('left', 'imebaki') }} <b class="num">{{ money(pledge.amount - pledge.paid) }}</b></div><div v-if="pledge.waiting" class="small">{{ t(`${money(pledge.waiting)} already waits for the treasurer.`, `${money(pledge.waiting)} tayari inasubiri mhazini.`) }}</div></div>
            <FormField v-else-if="!form.data.purpose" name="fund_id" :form="form" :label="t('For', 'Kwa ajili ya')" :options="open.map((f) => ({ value: f.id, label: tr(f) }))" required />
            <div class="row g-3">
                <div class="col-sm-6"><FormField name="amount" :form="form" type="number" inputmode="numeric" min="100" step="1" :label="t('Amount (TZS)', 'Kiasi (TZS)')" required /></div>
                <div class="col-sm-6"><FormField name="paid_on" :form="form" type="date" :max="today()" :label="t('Date paid', 'Tarehe ya malipo')" required /></div>
                <div class="col-12"><AccountField :form="form" :giving="!record" /></div>
                <div class="col-12"><FormField name="reference" :form="form" :label="t('Transaction reference', 'Namba ya muamala')" :required="!record && form.data.method !== 'Cash'" maxlength="60" /></div>
            </div>
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p>
            <button class="btn btn-primary" :disabled="form.sending">{{ record ? t('Save', 'Hifadhi') : t('Submit', 'Wasilisha') }}</button>
        </form>
    </AppModal>
</template>

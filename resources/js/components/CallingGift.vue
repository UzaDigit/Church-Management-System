<script setup>
import { computed } from 'vue';
import { store, useForm } from '../store';
import { money, t, today } from '../i18n';
/** The one-time gift: how to give, the form, and what is waiting. */
const props = defineProps({ gift: Object });
const emit = defineEmits(['sent']);
const form = useForm({ purpose: 'calling', fund_id: props.gift.fund_id, amount: props.gift.amount, method: 'M-Pesa', reference: '', paid_on: today() });
const methods = computed(() => store.state.methods.map((m) => ({ value: m, label: m === 'Cash' ? t('Cash', 'Taslimu') : m === 'Bank' ? t('Bank', 'Benki') : m })));
const send = async () => { if (await form.send('POST', 'contributions')) emit('sent'); };
</script>

<template>
    <section class="card"><div class="card-body d-grid gap-3">
        <div><h2 class="h3 mb-2">{{ t('Give once to support the ministry', 'Toa sadaka mara moja kusaidia huduma') }}</h2><p class="fs-2 fw-bold num mb-2">{{ money(gift.amount) }}</p>
            <p class="mb-0">{{ t('Your gift supports KDTC’s work and opens your full result. You give only once: you may take it again later at no cost.', 'Sadaka yako inasaidia kazi ya KDTC na inafungua matokeo yako yote. Unatoa mara moja tu: unaweza kurudia baadaye bila kutoa tena.') }}</p></div>
        <ul class="mb-0"><li>{{ t('Your score in all seven areas', 'Alama zako kwenye maeneo yote saba') }}</li><li>{{ t('Your first and second focus, and where to serve', 'Mkazo wa kwanza na wa pili, na mahali pa kuhudumu') }}</li><li>{{ t('What to watch for, and your 30-day step', 'Mambo ya kuangalia, na hatua yako ya siku 30') }}</li><li>{{ t('Your report in PDF and Word', 'Ripoti yako kwa PDF na Word') }}</li></ul>
        <div v-if="gift.pending" class="wait"><b>{{ t('Your gift is waiting to be confirmed.', 'Sadaka yako inasubiri kuthibitishwa.') }}</b> {{ t('The result opens as soon as the treasurer confirms it, and you will get a notice.', 'Matokeo yatafunguka mhazini akithibitisha, na utapata taarifa.') }}</div>
        <form v-else class="d-grid gap-3" @submit.prevent="send">
            <div class="wait"><b>{{ t('1. Send the gift', '1. Tuma sadaka') }}</b><div class="words">{{ gift.how }}</div></div><b>{{ t('2. Then record it here', '2. Kisha irekodi hapa') }}</b>
            <div class="row g-3"><div class="col-sm-6"><FormField name="amount" :form="form" type="number" inputmode="numeric" :min="gift.amount" step="1" :label="t('Amount (TZS)', 'Kiasi (TZS)')" required /></div><div class="col-sm-6"><FormField name="paid_on" :form="form" type="date" :max="today()" :label="t('Date paid', 'Tarehe ya malipo')" required /></div>
                <div class="col-sm-6"><FormField name="method" :form="form" :label="t('Paid by', 'Njia ya malipo')" :options="methods" /></div><div class="col-sm-6"><FormField name="reference" :form="form" :label="t('Transaction reference', 'Namba ya muamala')" :required="form.data.method !== 'Cash'" maxlength="60" /></div></div>
            <p v-if="form.problem || form.errors.purpose || form.errors.fund_id" class="text-danger mb-0">{{ form.problem || form.errors.purpose || form.errors.fund_id }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('I have given', 'Nimetoa sadaka') }}</button>
        </form>
        <p class="small text-secondary mb-0">{{ t('Not able to give now? Speak with a KDTC leader. An administrator can open it for you.', 'Huwezi kwa sasa? Zungumza na kiongozi wa KDTC. Msimamizi anaweza kukufungulia.') }}</p>
    </div></section>
</template>

<style scoped>.wait { background: var(--c-note); border-radius: .5rem; padding: .85rem 1rem; }</style>

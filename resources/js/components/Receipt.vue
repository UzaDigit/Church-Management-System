<script setup>
import { ref } from 'vue';
import { fund } from '../store';
import { date, money, t, tr } from '../i18n';
import SignBox from './SignBox.vue';
import Signatures from './Signatures.vue';
defineProps({ row: Object }); const people = ref([]);
defineEmits(['close']);
const print = () => window.print();
</script>

<template>
    <AppModal :title="t('Receipt', 'Risiti') + ' ' + row.receipt_no" @close="$emit('close')">
        <div class="receipt">
            <div class="text-center mb-3"><img src="/logo.png" alt="KDTC" width="64" class="mb-1"><div><b>Kingdom Discipleship Training Centre</b><br>{{ t('Receipt', 'Risiti') }} {{ row.receipt_no }}</div></div>
            <div v-for="[label, value] in [[t('Received from', 'Imepokelewa kutoka'), row.payer], [t('For', 'Kwa ajili ya'), tr(fund(row.fund_id))], [t('Amount', 'Kiasi'), money(row.amount)], [t('Paid by', 'Njia ya malipo'), [row.method, row.reference].filter(Boolean).join(' ')], [t('Date', 'Tarehe'), date(row.paid_on)]]" :key="label" class="list-row"><span class="text-secondary">{{ label }}</span><b>{{ value }}</b></div>
            <div class="d-none d-print-block"><Signatures :people="people" :lines="[['received', t('Received by', 'Imepokelewa na')]]" /></div>
        </div>
        <div class="d-print-none mt-3"><SignBox v-model="people" kind="receipt" :query="`id=${row.id}`" /></div>
        <button class="btn btn-primary mt-3 d-print-none" @click="print">{{ t('Print or save as PDF', 'Chapisha au hifadhi PDF') }}</button>
    </AppModal>
</template>

<script setup>
import { fund } from '../store';
import { date, money, t, tr } from '../i18n';
defineProps({ row: Object });
defineEmits(['close']);
const print = () => window.print();
</script>

<template>
    <AppModal :title="t('Receipt', 'Risiti') + ' ' + row.receipt_no" @close="$emit('close')">
        <div class="receipt">
            <div class="d-flex gap-3 align-items-center mb-3"><img src="/logo.png" alt="" width="68"><div><b>Kingdom Discipleship Training Centre</b><br>{{ t('Receipt', 'Risiti') }} {{ row.receipt_no }}</div></div>
            <div v-for="[label, value] in [[t('Received from', 'Imepokelewa kutoka'), row.payer], [t('For', 'Kwa ajili ya'), tr(fund(row.fund_id))], [t('Amount', 'Kiasi'), money(row.amount)], [t('Paid by', 'Njia ya malipo'), [row.method, row.reference].filter(Boolean).join(' ')], [t('Date', 'Tarehe'), date(row.paid_on)]]" :key="label" class="list-row"><span class="text-secondary">{{ label }}</span><b>{{ value }}</b></div>
        </div>
        <button class="btn btn-primary mt-3 d-print-none" @click="print">{{ t('Print or save as PDF', 'Chapisha au hifadhi PDF') }}</button>
    </AppModal>
</template>

<style>
@media print { body > *:not(.modal) { display: none !important; } .modal { position: static !important; } .modal-header, .modal-backdrop { display: none !important; } .modal-content { border: 0; } }
</style>

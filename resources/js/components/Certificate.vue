<script setup>
import { date, t } from '../i18n';
defineProps({ person: Object });
defineEmits(['close']);
const print = () => window.print();
</script>

<template>
    <AppModal :title="t('Certificate', 'Cheti')" @close="$emit('close')">
        <div class="cert"><img src="/logo.png" alt="KDTC" width="96"><div class="fw-bold mt-2">Kingdom Discipleship Training Centre</div>
            <h2>{{ t('Certificate of Completion', 'Cheti cha Kuhitimu') }}</h2><p>{{ t('This certifies that', 'Hii ni kuthibitisha kwamba') }}</p><div class="who">{{ person.name }}</div>
            <p>{{ t('has completed the ten weeks of the Purpose Discovery Journey', 'amemaliza wiki kumi za Safari ya Kugundua Kusudi') }}</p><p class="fw-bold">{{ date(person.completed_on) }}</p>
            <div class="sign"><span></span><b>Eng. Kabenda Balete</b><br>{{ t('Founder and Visionary Leader', 'Mwanzilishi na Kiongozi wa Maono') }}</div></div>
        <button class="btn btn-primary mt-3 d-print-none" @click="print">{{ t('Print or save as PDF', 'Chapisha au hifadhi PDF') }}</button>
    </AppModal>
</template>

<style scoped>
.cert { text-align: center; padding: 1.6rem 1.2rem; border: 3px solid var(--k-teal); outline: 2px solid var(--k-gold); outline-offset: -10px; background: #fffdf7; print-color-adjust: exact; } .cert h2 { font-size: 1.9rem; margin: 1rem 0; color: var(--k-teal); } .who { font-size: 2rem; font-weight: 900; line-height: 1.1; margin: .4rem 0 1rem; overflow-wrap: anywhere; } .sign span { display: block; width: 210px; margin: 3rem auto .4rem; border-top: 1px solid var(--k-deep); }
</style>

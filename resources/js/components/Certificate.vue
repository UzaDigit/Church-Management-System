<script setup>
import { t } from '../i18n';
import CertificateCard from './CertificateCard.vue';
defineProps({ item: Object });
defineEmits(['close']);
</script>

<template>
    <AppModal :title="t('Certificate', 'Cheti')" @close="$emit('close')"><CertificateCard :item="item" /><p class="mt-3 mb-2"><b>{{ item.name }}</b><br><span class="text-secondary">{{ item.number }}</span></p><a class="btn btn-primary" :href="`/export/certificate/${item.id}`" target="_blank" rel="noopener">{{ t('Open or download the PDF', 'Fungua au pakua PDF') }}</a></AppModal>
</template>

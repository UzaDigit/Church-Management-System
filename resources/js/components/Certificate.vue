<script setup>
import { t } from '../i18n';
import { copy } from '../share';
import CertificateCard from './CertificateCard.vue';
defineProps({ item: Object });
defineEmits(['close']);
</script>

<template>
    <AppModal :title="t('Certificate', 'Cheti')" @close="$emit('close')"><CertificateCard :item="item" /><p class="mt-3 mb-2"><b>{{ item.name }}</b><br><span class="text-secondary">{{ item.number }}</span></p><a class="btn btn-primary" :href="`/export/certificate/${item.id}`" target="_blank" rel="noopener">{{ t('Open or download the PDF', 'Fungua au pakua PDF') }}</a><p v-if="item.link" class="mt-3 mb-0 small" style="overflow-wrap: anywhere">{{ t('Link of the certificate: ', 'Link ya cheti: ') }}<a :href="item.link" target="_blank" rel="noopener">{{ item.link }}</a> <button class="btn btn-sm btn-outline-primary ms-1" @click="copy(item.link)">{{ t('Copy', 'Nakili') }}</button></p></AppModal>
</template>

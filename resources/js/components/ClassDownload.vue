<script setup>
import { ref } from 'vue';
import { named, t } from '../i18n';
import FilePreview from './FilePreview.vue';
import SignBox from './SignBox.vue';
/** The comparison of a class in Word, signed first if one wants. */
defineProps({ item: Object }); const open = ref(false);
</script>

<template>
    <button type="button" class="btn btn-sm btn-outline-primary" @click="open = true">{{ t('Download results in Word', 'Pakua matokeo kwa Word') }}</button>
    <AppModal v-if="open" :title="item.name ? named(item) : t('Comparison', 'Ulinganisho')" @close="open = false"><div class="d-grid gap-4"><SignBox kind="comparison" :query="`class=${item.id}`" /><div class="d-grid gap-2"><FilePreview :href="`/export/class-comparison/${item.id}.docx`" :title="item.name ? named(item) : t('Comparison', 'Ulinganisho')" /><a class="btn btn-outline-primary" :href="`/export/class-comparison/${item.id}.docx`">{{ t('Word document', 'Hati ya Word') }}</a></div></div></AppModal>
</template>

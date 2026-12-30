<script setup>
import { ref } from 'vue';
import { t } from '../i18n';
import Reader from './Reader.vue';
/** The Word file itself on the screen, page by page with its signatures, before it is downloaded. href is the same address as the download. */
defineProps({ href: String, title: String, disabled: Boolean });
const open = ref(false);
</script>

<template>
    <button type="button" class="btn btn-primary" :disabled="disabled" @click="open = true">{{ t('Preview', 'Hakiki kwanza') }}</button>
    <Reader v-if="open" own :item="{ title, file: href, file_name: 'x.docx', whole: true }" @close="open = false"><a class="btn btn-gold" :href="href">{{ t('Download in Word', 'Pakua kwa Word') }}</a></Reader>
</template>

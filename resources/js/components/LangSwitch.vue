<script setup>
import { computed } from 'vue';
import { locale, setLang } from '../i18n';
import Icon from './Icon.vue';
/** One button: the language sign and the language it changes to. */
const other = computed(() => (locale.lang === 'sw' ? ['en', 'EN', 'Change to English'] : ['sw', 'SW', 'Badili kwenda Kiswahili']));
</script>

<template><button type="button" class="top-btn" :lang="other[0]" :aria-label="other[2]" :title="other[2]" @click="setLang(other[0])"><Icon name="language" :size="22" /><b>{{ other[1] }}</b></button></template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { t } from '../i18n';
import Icon from './Icon.vue';
/** Light or dark. The choice stays on this device (public/theme.js). */
const dark = ref(window.kdtcTheme?.dark() ?? false);
const flip = () => { dark.value = !dark.value; window.kdtcTheme?.choose(dark.value); };
const follow = () => { dark.value = window.kdtcTheme.dark(); };
onMounted(() => window.addEventListener('kdtc-theme', follow)); onBeforeUnmount(() => window.removeEventListener('kdtc-theme', follow));
</script>

<template><button type="button" class="top-btn" :aria-label="dark ? t('Light mode', 'Mwonekano wa mwanga') : t('Dark mode', 'Mwonekano wa giza')" :title="dark ? t('Light mode', 'Mwonekano wa mwanga') : t('Dark mode', 'Mwonekano wa giza')" @click="flip"><Icon :name="dark ? 'sun' : 'moon'" :size="20" /></button></template>

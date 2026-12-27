<script setup>
import Icon from '../components/Icon.vue';
import LangSwitch from '../components/LangSwitch.vue';
import ThemeSwitch from '../components/ThemeSwitch.vue';
import SiteFooter from '../components/SiteFooter.vue';
import { t } from '../i18n';
defineProps({ width: { type: Number, default: 580 } });
</script>

<template>
    <header style="background: var(--k-teal); color: var(--k-cream)"><div class="container-xl d-flex align-items-center gap-2 gap-sm-3 py-2"><RouterLink to="/"><img src="/logo.png" alt="KDTC" width="48" height="48"></RouterLink><b class="site-name">Kingdom Discipleship Training Centre</b><ThemeSwitch /><LangSwitch /><RouterLink to="/" class="top-btn" :aria-label="t('Home', 'Mwanzo')" :title="t('Home', 'Mwanzo')"><Icon name="houseDoor" :size="21" /></RouterLink></div></header>
    <main class="container py-4" :style="{ maxWidth: width + 'px', minHeight: '60vh' }"><slot /></main>
    <SiteFooter />
</template>

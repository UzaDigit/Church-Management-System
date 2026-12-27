<script setup>
import LangSwitch from '../components/LangSwitch.vue';
import SiteFooter from '../components/SiteFooter.vue';
import { t } from '../i18n';
defineProps({ width: { type: Number, default: 580 } });
</script>

<template>
    <header style="background: var(--k-teal); color: var(--k-cream)"><div class="container-xl d-flex align-items-center gap-3 py-2"><RouterLink to="/"><img src="/logo.png" alt="KDTC" width="48" height="48"></RouterLink><div class="site-name"><b>KDTC</b><span>Kingdom Discipleship Training Centre</span></div><LangSwitch /><RouterLink to="/" class="btn btn-sm btn-gold">{{ t('Home', 'Mwanzo') }}</RouterLink></div></header>
    <main class="container py-4" :style="{ maxWidth: width + 'px', minHeight: '60vh' }"><slot /></main>
    <SiteFooter />
</template>

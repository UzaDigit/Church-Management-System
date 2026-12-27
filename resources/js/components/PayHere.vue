<script setup>
import { say } from '../store';
import { t } from '../i18n';
import Icon from './Icon.vue';
import { ACCOUNT_ICON } from '../accounts';
/** KDTC's accounts with their numbers, and a button that copies the number. */
defineProps({ accounts: Array });
const copy = async (a) => { try { await navigator.clipboard.writeText(a.number); say(t('Number copied', 'Namba imenakiliwa')); } catch { say(a.number); } };
</script>

<template><ul class="pay"><li v-for="a in accounts" :key="a.id"><Icon :svg="ACCOUNT_ICON(a.method)" :size="24" /><div><b>{{ a.name }}</b><span v-if="a.number" class="num">{{ a.number }}</span><small v-if="a.holder">{{ a.holder }}</small><small v-if="a.note">{{ a.note }}</small></div><button v-if="a.number" type="button" class="btn btn-sm btn-outline-primary" @click="copy(a)">{{ t('Copy', 'Nakili') }}</button></li></ul></template>

<style scoped>
.pay { list-style: none; margin: 0; padding: 0; display: grid; gap: .6rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); } li { display: flex; align-items: center; gap: .9rem; padding: .8rem 1rem; border-radius: .7rem; background: var(--c-soft); } li > div { flex: 1; min-width: 0; } li > :first-child { color: var(--t-deep); } b, span, small { display: block; line-height: 1.3; overflow-wrap: anywhere; } .num { font-size: 1.25rem; font-weight: 800; letter-spacing: .02em; } small { color: var(--t-dim); font-size: .92rem; }
</style>

<script setup>
import { computed } from 'vue';
import { store } from '../store';
import { t } from '../i18n';
/** Call or WhatsApp the person who helps with one topic; without one, KDTC's own numbers. The administrator changes them in "Website and policies". */
const props = defineProps({ topic: String, words: String, label: String });
const c = computed(() => store.state.public.contact);
const lines = computed(() => { const own = c.value.lines.filter((l) => l.topic === props.topic); if (own.length) return own; const main = []; if (c.value.phone) main.push({ phone: c.value.phone, call: true, whatsapp: c.value.whatsapp === c.value.phone }); if (c.value.whatsapp && c.value.whatsapp !== c.value.phone) main.push({ phone: c.value.whatsapp, call: false, whatsapp: true }); return main; });
const wa = (n) => `https://wa.me/${n.replace(/\D/g, '')}?text=${encodeURIComponent(props.words ?? 'Shalom KDTC')}`;
</script>

<template><span v-if="lines.length" class="help"><b>{{ label ?? t('Need help?', 'Unahitaji msaada?') }}</b><span v-for="(l, i) in lines" :key="i"><template v-if="l.name">{{ ' ' + l.name }}:</template>{{ ' ' }}<a v-if="l.call" :href="`tel:${l.phone}`">{{ t('Call', 'Piga simu') }}</a><template v-if="l.call && l.whatsapp"> · </template><a v-if="l.whatsapp" :href="wa(l.phone)" target="_blank" rel="noopener">WhatsApp</a></span></span></template>

<style scoped>.help { display: block; } .help a { display: inline-block; padding: .3rem 0; font-weight: 700; }</style>

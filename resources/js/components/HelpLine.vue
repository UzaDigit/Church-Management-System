<script setup>
import { computed } from 'vue';
import { store } from '../store';
import { t } from '../i18n';
import Icon from './Icon.vue';
/** Call or WhatsApp the person who helps with one topic; without one, KDTC's own numbers. The administrator changes them in "Website and policies". */
const props = defineProps({ topic: String, words: String, label: String, boxed: Boolean });
const c = computed(() => store.state.public.contact);
const lines = computed(() => { const own = c.value.lines.filter((l) => l.topic === props.topic); if (own.length) return own; const main = []; if (c.value.phone) main.push({ phone: c.value.phone, call: true, whatsapp: c.value.whatsapp === c.value.phone }); if (c.value.whatsapp && c.value.whatsapp !== c.value.phone) main.push({ phone: c.value.whatsapp, call: false, whatsapp: true }); return main; });
const wa = (n) => `https://wa.me/${n.replace(/\D/g, '')}?text=${encodeURIComponent(props.words ?? 'Shalom KDTC')}`;
</script>

<template><div v-if="lines.length" class="help" :class="{ boxed }"><b>{{ label ?? t('Need help?', 'Unahitaji msaada?') }}</b><div v-for="(l, i) in lines" :key="i" class="who" :class="{ plain: !l.name }"><span v-if="l.name">{{ l.name }}</span><a v-if="l.call" class="call" :href="`tel:${l.phone}`"><Icon name="phone" />{{ t('Call', 'Piga simu') }}</a><a v-if="l.whatsapp" class="wa" :href="wa(l.phone)" target="_blank" rel="noopener"><Icon name="whatsapp" size="1.25em" />WhatsApp</a></div></div></template>

<style scoped>.boxed { background: var(--c-soft); border-radius: .75rem; padding: 1rem; } .help { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .9rem; } .who { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; } .who.plain { display: contents; } .help a { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; min-height: 44px; padding: .4rem 1rem; border-radius: 22px; font-weight: 800; text-decoration: none; color: #fff; white-space: nowrap; } .help .call { background: var(--k-act); } .help .wa { background: #0f7a45; } .help a:hover { filter: brightness(1.12); }
/* On a phone: the question on its own line, then the two buttons side by side, the same width. */
@media (max-width: 575px) { .help > b { width: 100%; } .help { gap: .5rem; } .who { width: 100%; } .who span:first-child:not(.icon) { width: 100%; } .who a { flex: 1 1 0; } }</style>

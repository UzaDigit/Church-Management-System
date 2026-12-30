<script setup>
import { computed } from 'vue';
import Icon from './Icon.vue';
import { t } from '../i18n';
/** Call and WhatsApp for one person, the same everywhere. round: only the two signs, for long lists. words: what the WhatsApp message begins with. */
const props = defineProps({ phone: String, name: String, words: String, round: Boolean });
const wa = computed(() => `https://wa.me/${props.phone.replace(/\D/g, '')}${props.words ? `?text=${encodeURIComponent(props.words)}` : ''}`);
</script>

<template>
    <div v-if="phone" class="reach" :class="{ round }"><a class="call" :href="`tel:${phone}`" :aria-label="t(`Call ${name ?? ''}`, `Piga simu ${name ?? ''}`)"><Icon name="phone" :size="round ? 18 : 16" /><span v-if="!round">{{ t('Call', 'Piga simu') }}</span></a><a class="chat" :href="wa" target="_blank" rel="noopener" :aria-label="`WhatsApp ${name ?? ''}`"><Icon name="whatsapp" :size="round ? 20 : 18" /><span v-if="!round">WhatsApp</span></a></div>
</template>

<style scoped>
.reach { display: flex; flex-wrap: nowrap; gap: .5rem; flex: none; } a { display: inline-flex; align-items: center; justify-content: center; gap: .45rem; min-width: 44px; min-height: 44px; padding: 0 .9rem; border: 1px solid var(--t-act); border-radius: .5rem; color: var(--t-act); font-weight: 700; font-size: .95rem; line-height: 1; text-decoration: none; white-space: nowrap; } a:hover, a:focus-visible { background: var(--c-soft); }
.chat { background: var(--k-act); border-color: var(--k-act); color: #fff; } .chat:hover, .chat:focus-visible { background: var(--k-deep); } .round a { width: 44px; padding: 0; border-radius: 50%; }
</style>

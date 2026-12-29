<script setup>
import { computed, ref } from 'vue';
import Icon from './Icon.vue';
import { copy } from '../share';
import { t } from '../i18n';
/** Anyone, member or visitor, may send this address to someone. 'to' is a page of this site that opens without an account; its picture and name for WhatsApp come from the server. */
const props = defineProps({ to: String, title: String, text: String, heading: String, label: String, bare: Boolean, look: { type: String, default: 'btn-outline-primary' } });
const open = ref(false); const native = !!navigator.share;
const link = computed(() => location.origin + props.to); const words = computed(() => `${props.text} ${link.value}`);
const more = () => navigator.share({ title: props.title, text: words.value }).then(() => { open.value = false; }, () => {});
</script>

<template>
    <button type="button" class="btn" :class="look" :aria-label="`${label ?? t('Share', 'Shiriki')}: ${title}`" @click="open = true"><Icon name="link" :class="{ 'me-2': !bare }" /><template v-if="!bare">{{ label ?? t('Share', 'Shiriki') }}</template></button>
    <AppModal v-if="open" :title="heading ?? t('Share: ', 'Shiriki: ') + title" @close="open = false"><p class="words text-break">{{ words }}</p>
        <div class="d-grid gap-2"><a class="btn btn-primary" :href="`https://wa.me/?text=${encodeURIComponent(words)}`" target="_blank" rel="noopener"><Icon name="whatsapp" class="me-2" />WhatsApp</a><a class="btn btn-outline-primary" :href="`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(link)}`" target="_blank" rel="noopener"><Icon name="facebook" class="me-2" />Facebook</a><button type="button" class="btn btn-outline-primary" @click="copy(link)"><Icon name="link" class="me-2" />{{ t('Copy the link', 'Nakili link') }}</button><button v-if="native" type="button" class="btn btn-outline-primary" @click="more">{{ t('SMS, email and other apps', 'SMS, barua pepe na app nyingine') }}</button></div></AppModal>
</template>

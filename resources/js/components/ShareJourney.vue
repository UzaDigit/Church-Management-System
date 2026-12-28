<script setup>
import { computed, ref } from 'vue';
import Icon from './Icon.vue';
import { copy } from '../share';
import { t } from '../i18n';
/** Anyone, member or visitor, may send the link of the short journey of salvation to someone. */
defineProps({ plain: Boolean });
const open = ref(false); const link = `${location.origin}/safari`; const native = !!navigator.share;
const words = computed(() => t(`A short journey of salvation: four short stops, five minutes. Anyone is welcome, no registration needed. ${link}`, `Safari Fupi ya Wokovu: vituo vinne vifupi, dakika tano. Kila mtu anakaribishwa, huhitaji kujisajili. ${link}`));
const more = () => navigator.share({ title: t('A short journey of salvation', 'Safari Fupi ya Wokovu'), text: words.value }).then(() => { open.value = false; }, () => {});
</script>

<template>
    <button type="button" class="btn" :class="plain ? 'btn-outline-light' : 'btn-outline-primary'" @click="open = true">💌 {{ t('Share the link', 'Shiriki link') }}</button>
    <AppModal v-if="open" :title="t('Share this journey', 'Mshirikishe mtu safari hii')" @close="open = false"><p class="words">{{ words }}</p>
        <div class="d-grid gap-2"><a class="btn btn-primary" :href="`https://wa.me/?text=${encodeURIComponent(words)}`" target="_blank" rel="noopener"><Icon name="whatsapp" class="me-2" />WhatsApp</a><a class="btn btn-outline-primary" :href="`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(link)}`" target="_blank" rel="noopener"><Icon name="facebook" class="me-2" />Facebook</a><button type="button" class="btn btn-outline-primary" @click="copy(link)"><Icon name="link" class="me-2" />{{ t('Copy the link', 'Nakili link') }}</button><button v-if="native" type="button" class="btn btn-outline-primary" @click="more">{{ t('SMS, email and other apps', 'SMS, barua pepe na app nyingine') }}</button></div></AppModal>
</template>

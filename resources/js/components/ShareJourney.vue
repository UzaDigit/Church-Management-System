<script setup>
import ShareLink from './ShareLink.vue';
import { t } from '../i18n';
/** The link of the short journey of salvation. */
defineProps({ plain: Boolean });
</script>

<template>
    <ShareLink to="/safari" :look="plain ? 'btn-outline-light' : 'btn-outline-primary'" :label="t('Share the link', 'Shiriki link')" :title="t('A short journey of salvation', 'Safari Fupi ya Wokovu')" :heading="t('Share this journey', 'Mshirikishe mtu safari hii')"
        :text="t('A short journey of salvation: four short stops, five minutes. Anyone is welcome, no registration needed.', 'Safari Fupi ya Wokovu: vituo vinne vifupi, dakika tano. Kila mtu anakaribishwa, huhitaji kujisajili.')" />
</template>

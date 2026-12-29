<script setup>
import { computed } from 'vue';
import ShareLink from './ShareLink.vue';
import { date, named, t, undated, weekday } from '../i18n';
/** The link of one class. It opens the class on the public page, with its lessons. */
const props = defineProps({ c: Object, look: String });
const begins = computed(() => (undated(props.c) || props.c.starts_on < new Date().toISOString().slice(0, 10) ? '' : t(` It begins on ${weekday(props.c.starts_on)} ${date(props.c.starts_on)}.`, ` Linaanza ${weekday(props.c.starts_on)} ${date(props.c.starts_on)}.`)));
</script>

<template>
    <ShareLink :to="`/darasa/${c.id}`" :look="look" :title="named(c)" :text="t(`KDTC class: ${named(c)}. ${c.weeks.length} lessons.${begins} See the lessons and join here:`, `Darasa la KDTC: ${named(c)}. Masomo ${c.weeks.length}.${begins} Tazama masomo na ujiunge hapa:`)" />
</template>

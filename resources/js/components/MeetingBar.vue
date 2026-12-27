<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { load, serverNow, store } from '../store';
import { t, tr } from '../i18n';
import MeetingLink from './MeetingLink.vue';
/** On every member page: a meeting that is on, or begins within an hour. */
const now = ref(serverNow()); let tick;
onMounted(() => { tick = setInterval(() => { now.value = serverNow(); }, 10000); }); onBeforeUnmount(() => clearInterval(tick));
const rows = computed(() => (store.state.meetings ?? []).filter((m) => m.meeting.until * 1000 > now.value && m.meeting.at * 1000 - now.value < 36e5));
</script>

<template>
    <div v-if="rows.length" class="d-grid gap-2 mb-3 d-print-none" role="status"><div v-for="m in rows" :key="m.key" class="bar" :class="{ live: m.meeting.live }"><div><b>{{ tr(m, 'title') }}</b><div class="small">{{ m.meeting.live ? (m.meeting.online ? t('On now. Join now.', 'Linaendelea sasa. Jiunge.') : t('On now.', 'Linaendelea sasa.')) : t('Begins soon.', 'Linaanza hivi karibuni.') }}</div></div><MeetingLink :meeting="m.meeting" big @due="load" /></div></div>
</template>

<style scoped>.bar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .6rem 1rem; padding: .8rem 1rem; border-radius: .7rem; background: var(--c-note); border: 1px solid var(--k-gold); } .live { background: var(--k-teal); color: var(--k-cream); }</style>

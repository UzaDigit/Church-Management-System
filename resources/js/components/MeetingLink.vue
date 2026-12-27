<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { api, serverNow } from '../store';
import { clock, t } from '../i18n';
/** The button of an online meeting: when it begins, a countdown in the last hour, then "Join now". The server gives the link only at the time. */
const props = defineProps({ meeting: Object, big: Boolean }); const emit = defineEmits(['due']);
const now = ref(serverNow()); let tick; let asked = 0;
const left = computed(() => props.meeting.at * 1000 - now.value);
const online = computed(() => props.meeting.online !== false);
const over = computed(() => props.meeting.until * 1000 < now.value);
const at = computed(() => clock(new Date(props.meeting.at * 1000).toLocaleTimeString('en-GB', { timeZone: 'Africa/Dar_es_Salaam', hour: '2-digit', minute: '2-digit' })));
const count = computed(() => { const s = Math.max(0, Math.ceil(left.value / 1000)); return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`; });
// At the time, ask for the link. Again after a few seconds if the internet was away.
onMounted(() => { tick = setInterval(() => { now.value = serverNow(); if (left.value <= 0 && !props.meeting.live && !over.value && Date.now() - asked > 8000) { asked = Date.now(); emit('due'); } }, 1000); });
onBeforeUnmount(() => clearInterval(tick));
// Tells the office that the person came in. The meeting opens whether this works or not.
const joined = () => { if (props.meeting.mark) api('POST', props.meeting.mark[0], props.meeting.mark[1]).catch(() => {}); };
</script>

<template>
    <div v-if="!over" class="meet"><a v-if="meeting.live && meeting.url" class="btn btn-gold" :class="{ 'btn-sm': !big }" :href="meeting.url" target="_blank" rel="noopener noreferrer" @click="joined"><i aria-hidden="true"></i>{{ t('Join now', 'Jiunge sasa') }}</a>
        <RouterLink v-else-if="meeting.live && !online" class="btn btn-gold" :class="{ 'btn-sm': !big }" to="/app/classes"><i aria-hidden="true"></i>{{ t('Open the class', 'Fungua darasa') }}</RouterLink>
        <template v-else><span v-if="left < 0" class="small">{{ t('Opening…', 'Inafunguka…') }}</span><span v-else-if="left < 36e5" class="small"><b class="num">{{ count }}</b> {{ online ? t('until the link opens', 'link ifunguke') : t('until it begins', 'hadi kuanza') }}</span><span v-else class="small text-secondary">{{ (online ? t('The link opens at ', 'Link itafunguka ') : t('Begins at ', 'Linaanza ')) + at }}</span><a v-if="meeting.leads && meeting.url" class="btn btn-sm btn-outline-primary" :href="meeting.url" target="_blank" rel="noopener noreferrer">{{ t('Prepare the meeting', 'Andaa mkutano') }}</a></template></div>
</template>

<style scoped>.meet { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; } i { display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: #c62828; margin-right: .5rem; animation: beat 1.4s infinite; } @keyframes beat { 50% { opacity: .25; } } @media (prefers-reduced-motion: reduce) { i { animation: none; } } .num { font-variant-numeric: tabular-nums; }</style>

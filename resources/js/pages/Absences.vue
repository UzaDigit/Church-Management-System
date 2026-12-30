<script setup>
import { computed, ref } from 'vue';
import { act, ask, store, usePage } from '../store';
import { word } from '../labels';
import AbsenceBox from '../components/AbsenceBox.vue';
import { clock, date, t, tr, weekday } from '../i18n';
/** What a member has told the leaders they will miss. It is told in a small window (AbsenceBox), here and on the home page, the calendar and the classes. */
const page = usePage('absences', { sessions: [] }); const telling = ref(false);
const told = computed(() => page.data.sessions.filter((s) => s.absence));
const when = (s) => (s.month_only ? date(s.on, true) : `${weekday(s.on)}, ${date(s.on)}${s.until ? ` – ${date(s.until)}` : ''}${s.time ? `, ${clock(s.time)}` : ''}`);
const back = async (s) => { if (await ask(t(`Will you attend ${tr(s, 'title')} after all? The leaders will be told.`, `Je, sasa utahudhuria ${tr(s, 'title')}? Viongozi watajulishwa.`)) && await act('DELETE', `absences/${s.absence.id}`)) page.reload(); };
</script>

<template>
    <div class="d-grid gap-4 wrap"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h1 class="mb-0">{{ t('I will not attend', 'Sitahudhuria') }}</h1><button type="button" class="btn btn-primary" @click="telling = true">{{ t('Tell the leaders', 'Toa taarifa') }}</button></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <section v-if="page.ready" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('You have told the leaders', 'Umeshatoa taarifa') }}</h2><p v-if="!told.length" class="mb-0">{{ t('Nothing yet. For a later event, open it on the calendar.', 'Bado hakuna. Kwa tukio la baadaye, lifungue kwenye kalenda.') }}</p><div v-for="s in told" :key="`${s.type}-${s.id}`" class="list-row"><div><b>{{ tr(s, 'title') }}</b><div class="small">{{ when(s) }}</div><div class="small">{{ word('absence', s.absence.reason) }}<template v-if="s.absence.note">: {{ s.absence.note }}</template></div><span class="badge" :class="s.absence.seen ? 'b-ok' : 'b-plain'">{{ s.absence.seen ? t('Seen by the leaders', 'Viongozi wameiona') : t('Sent', 'Imetumwa') }}</span></div><button type="button" class="btn btn-sm btn-outline-primary" :disabled="store.busy" @click="back(s)">{{ t('I will attend', 'Nitahudhuria') }}</button></div></div></section>
        <AbsenceBox v-if="telling" @close="telling = false" @sent="page.reload()" />
    </div>
</template>

<style scoped>
.wrap { max-width: 760px; }
</style>

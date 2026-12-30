<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { act, ask, store, useForm, usePage } from '../store';
import { choices, word } from '../labels';
import { clock, date, t, tr, weekday } from '../i18n';
/** A member tells the leaders beforehand which events or lessons they will miss, one or many at once, and why. */
const route = useRoute(); const page = usePage('absences', { sessions: [] });
const form = useForm({ items: [], reason: null, note: '' });
const key = (s) => `${s.type}-${s.id}`; const asked = Number(route.query.event);
const told = computed(() => page.data.sessions.filter((s) => s.absence));
// Only what comes next, and the event whose button was pressed on the calendar.
const shown = computed(() => page.data.sessions.filter((s) => !s.absence && (s.next || (s.type === 'event' && s.id === asked))));
watch(() => page.ready, (r) => { if (!r) return; const c = Number(route.query.class); const s = shown.value.find((x) => (asked ? x.type === 'event' && x.id === asked : c && x.class === c)); if (s) form.data.items = [key(s)]; }, { immediate: true });
const when = (s) => (s.month_only ? date(s.on, true) : `${weekday(s.on)}, ${date(s.on)}${s.until ? ` – ${date(s.until)}` : ''}${s.time ? `, ${clock(s.time)}` : ''}`);
const send = async () => { if (await form.send('POST', 'absences')) { form.reset({ items: [], reason: null, note: '' }); await page.reload(); window.scrollTo(0, 0); } };
const back = async (s) => { if (await ask(t(`Will you attend ${tr(s, 'title')} after all? The leaders will be told.`, `Je, sasa utahudhuria ${tr(s, 'title')}? Viongozi watajulishwa.`)) && await act('DELETE', `absences/${s.absence.id}`)) page.reload(); };
</script>

<template>
    <div class="d-grid gap-4 wrap"><div><h1 class="mb-1">{{ t('I will not attend', 'Sitahudhuria') }}</h1><p class="mb-0">{{ t('Choose what you will miss and give the reason. The leaders are told at once.', 'Chagua utakachokosa na utoe sababu. Viongozi watajulishwa mara moja.') }}</p></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <section v-if="told.length" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('You have told the leaders', 'Umeshatoa taarifa') }}</h2><div v-for="s in told" :key="key(s)" class="list-row"><div><b>{{ tr(s, 'title') }}</b><div class="small">{{ when(s) }}</div><div class="small">{{ word('absence', s.absence.reason) }}<template v-if="s.absence.note">: {{ s.absence.note }}</template></div><span class="badge" :class="s.absence.seen ? 'b-ok' : 'b-plain'">{{ s.absence.seen ? t('Seen by the leaders', 'Viongozi wameiona') : t('Sent', 'Imetumwa') }}</span></div><button type="button" class="btn btn-sm btn-outline-primary" :disabled="store.busy" @click="back(s)">{{ t('I will attend', 'Nitahudhuria') }}</button></div></div></section>

        <form v-if="page.ready" class="card" @submit.prevent="send"><div class="card-body d-grid gap-3"><h2 class="card-title mb-0">{{ t('What will you miss?', 'Utakosa nini?') }}</h2>
            <p v-if="!shown.length" class="mb-0">{{ told.length ? t('You have already told the leaders about what comes next.', 'Umeshatoa taarifa kuhusu yanayofuata.') : t('There is no coming event or lesson to choose.', 'Hakuna tukio wala somo linalokuja la kuchagua.') }}</p>
            <template v-else><div><label v-for="s in shown" :key="key(s)" class="pick" :class="{ on: form.data.items.includes(key(s)) }"><input v-model="form.data.items" type="checkbox" class="form-check-input" :value="key(s)"><span><b>{{ tr(s, 'title') }}</b><small>{{ when(s) }}</small></span></label><p class="small text-secondary mb-0">{{ t('Only the next ones are here. For a later event, open it on the calendar.', 'Hapa yapo yanayofuata tu. Kwa tukio la baadaye, lifungue kwenye kalenda.') }} <RouterLink :to="{ name: 'activities' }">{{ t('Calendar', 'Kalenda') }}</RouterLink></p></div>
                <p v-if="form.errors.items" class="text-danger mb-0">{{ form.errors.items }}</p>
                <FormField name="reason" :form="form" :label="t('Reason', 'Sababu')" :empty="t('Choose', 'Chagua')" :options="choices('absence')" required />
                <FormField name="note" type="textarea" rows="2" :form="form" :label="form.data.reason === 'other' ? t('Write the reason', 'Andika sababu') : t('More words (optional)', 'Maelezo zaidi (si lazima)')" maxlength="500" :required="form.data.reason === 'other'" />
                <p class="small text-secondary mb-0">{{ t('Only the leaders who take attendance, and the teacher of the class, read this.', 'Hii inasomwa na viongozi wa mahudhurio na mwalimu wa darasa tu.') }}</p>
                <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending || !form.data.items.length || !form.data.reason">{{ form.data.items.length > 1 ? t(`Send for ${form.data.items.length}`, `Tuma kwa ${form.data.items.length}`) : t('Send', 'Tuma') }}</button></template></div></form>
    </div>
</template>

<style scoped>
.wrap { max-width: 760px; } .pick { display: flex; align-items: center; gap: .85rem; min-height: 56px; padding: .55rem .8rem; margin-bottom: .45rem; border: 1px solid var(--c-line); border-radius: .6rem; cursor: pointer; line-height: 1.3; } .pick.on { background: var(--c-soft); box-shadow: inset 0 0 0 2px var(--k-gold); } .pick input { flex: none; margin: 0; width: 1.4em; height: 1.4em; } .pick small { display: block; color: var(--t-dim); }
</style>

<script setup>
import { computed, ref } from 'vue';
import { act, ask, store, useForm, usePage } from '../store';
import SearchPick from '../components/SearchPick.vue';
import { choices, word } from '../labels';
import { clock, date, t, tr, weekday } from '../i18n';
/** Who serves at each event of the coming two months. Everyone sees it; whoever manages the event gives the duties; the person answers. */
const page = usePage('duties', { events: [], people: [] });
const after = async (promise) => { if (await promise) page.reload(); return promise; };
const mine = computed(() => page.data.events.flatMap((e) => e.duties.filter((d) => d.mine).map((d) => ({ ...d, e }))));
const wide = ref(false); const filled = computed(() => page.data.events.filter((e) => e.duties.length || e.can_manage));
const shown = computed(() => (wide.value ? filled.value : filled.value.slice(0, 8)));
const at = (e) => `${weekday(e.starts_on)}, ${date(e.starts_on)}${e.start_time ? `, ${clock(e.start_time)}` : ''}`;
const yes = (d) => after(act('POST', `duties/${d.id}/answer`, { yes: true }));
const saying = ref(null); const no = useForm({ yes: false, reason: '' });
const sayNo = async () => { if (await no.send('POST', `duties/${saying.value.id}/answer`)) { saying.value = null; page.reload(); } };
// ---- giving duties
const giving = ref(null); const form = useForm({ role: null, user_id: null, note: '' });
const start = (e) => { form.reset({ role: choices('duties').find((c) => !e.duties.some((d) => d.role === c.value))?.value ?? choices('duties')[0]?.value, user_id: null, note: '' }); giving.value = e; };
// Those who serve that day already are shown so, and those who served least come first.
const busy = computed(() => { const m = {}; page.data.events.filter((e) => e.starts_on === giving.value?.starts_on).forEach((e) => e.duties.forEach((d) => { if (d.answer !== 'no') (m[d.user_id] ??= []).push(word('duties', d.role)); })); return m; });
const people = computed(() => [...page.data.people].sort((a, b) => !!busy.value[a.id] - !!busy.value[b.id] || a.times - b.times).map((p) => ({ value: p.id, label: p.name, note: [busy.value[p.id] && t('that day: ', 'siku hiyo: ') + busy.value[p.id].join(', '), p.gift && t(p.gift.en, p.gift.sw), p.times ? t(`served ${p.times}`, `amehudumu mara ${p.times}`) : t('not served yet', 'hajahudumu')].filter(Boolean).join(' · ') })));
const give = async () => { if (await form.send('POST', `activities/${giving.value.id}/duties`)) { giving.value = null; page.reload(); } };
const drop = async (d) => { if (await ask(t(`Take ${d.name} off this duty?`, `Umwondoe ${d.name} kwenye zamu hii?`))) after(act('DELETE', `duties/${d.id}`)); };
const copy = (e) => after(act('POST', `activities/${e.id}/duties/copy`));
const MARK = { yes: ['b-ok', () => t('Will serve', 'Atahudumu')], no: ['b-no', () => t('Cannot', 'Hataweza')], null: ['b-wait', () => t('Not answered', 'Hajajibu')] };
</script>

<template>
    <div class="d-grid gap-4">
        <h1 class="mb-0">{{ t('Serving roster', 'Zamu za kuhudumu') }}</h1>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <section v-if="page.ready"><h2 class="h4">{{ t('My duties', 'Zamu zangu') }}</h2><p v-if="!mine.length" class="text-secondary mb-0">{{ t('You have no duty in the next two months.', 'Huna zamu ndani ya miezi miwili ijayo.') }}</p>
            <div class="mine"><article v-for="d in mine" :key="d.id" :class="{ wait: !d.answer }"><h3>{{ word('duties', d.role) }}</h3><div>{{ tr(d.e, 'title') }}</div><div class="fw-bold">{{ at(d.e) }}</div><p v-if="d.note" class="mb-0 words">{{ d.note }}</p><div class="d-flex flex-wrap align-items-center gap-2 mt-2"><template v-if="!d.answer"><button class="btn btn-primary" :disabled="store.busy" @click="yes(d)">{{ t('I will serve', 'Nitahudumu') }}</button><button class="btn btn-outline-primary" @click="no.reset({ yes: false, reason: '' }); saying = d">{{ t('I cannot', 'Sitaweza') }}</button></template><template v-else><span class="badge" :class="MARK[d.answer][0]">{{ d.answer === 'yes' ? t('You said yes', 'Umekubali') : t('You said you cannot', 'Umesema hutaweza') }}</span><button v-if="d.answer === 'yes'" class="btn btn-link btn-sm p-0" @click="no.reset({ yes: false, reason: '' }); saying = d">{{ t('I cannot any more', 'Sitaweza tena') }}</button><button v-else class="btn btn-link btn-sm p-0" @click="yes(d)">{{ t('I can now', 'Sasa nitaweza') }}</button></template></div></article></div></section>

        <section v-if="page.ready"><h2 class="h4">{{ t('Coming events', 'Matukio yajayo') }}</h2><p v-if="!filled.length" class="text-secondary mb-0">{{ t('No roster has been made yet.', 'Bado hakuna zamu zilizopangwa.') }}</p>
            <div class="days"><article v-for="e in shown" :key="e.id" class="card"><div class="card-body d-flex flex-column"><div class="fw-bold on">{{ at(e) }}</div><h3>{{ tr(e, 'title') }}</h3>
                <div v-for="d in e.duties" :key="d.id" class="duty"><div><small>{{ word('duties', d.role) }}</small><b>{{ d.name }}</b><span v-if="d.reason" class="small">{{ d.reason }}</span></div><span class="badge" :class="MARK[d.answer][0]">{{ MARK[d.answer][1]() }}</span><button v-if="e.can_manage" type="button" class="off" :aria-label="t('Take off: ', 'Ondoa: ') + d.name" @click="drop(d)">×</button></div>
                <p v-if="!e.duties.length" class="text-secondary">{{ t('Nobody yet.', 'Bado hakuna mtu.') }}</p>
                <div v-if="e.can_manage" class="d-flex flex-wrap gap-2 mt-auto pt-2"><button class="btn btn-sm btn-primary" @click="start(e)">+ {{ t('Add a duty', 'Ongeza zamu') }}</button><button v-if="e.weekly && !e.duties.length" class="btn btn-sm btn-outline-primary" :disabled="store.busy" @click="copy(e)">{{ t('Same as last time', 'Kama wiki iliyopita') }}</button></div></div></article></div>
            <button v-if="filled.length > 8" class="btn btn-outline-primary mt-3" @click="wide = !wide">{{ wide ? t('Show fewer', 'Punguza') : t(`Show all ${filled.length}`, `Onyesha yote ${filled.length}`) }}</button></section>

        <AppModal v-if="giving" :title="`${tr(giving, 'title')}, ${date(giving.starts_on)}`" @close="giving = null"><form class="d-grid gap-3" @submit.prevent="give"><FormField name="role" :form="form" :label="t('Duty', 'Zamu')" :options="choices('duties')" /><div><label class="form-label" for="who">{{ t('Who', 'Nani') }}</label><SearchPick id="who" v-model="form.data.user_id" :options="people" :find="t('Search a name', 'Tafuta jina')" /><div v-if="form.errors.user_id" class="text-danger small mt-1">{{ form.errors.user_id }}</div><div class="form-text">{{ t('Those who served least in the last 60 days come first.', 'Waliohudumu mara chache ndani ya siku 60 wanatangulia.') }}</div></div><FormField name="note" :form="form" :label="t('Note, for example the topic', 'Maelezo, kwa mfano mada')" maxlength="200" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending || !form.data.user_id">{{ t('Save and tell them', 'Hifadhi na umjulishe') }}</button></form></AppModal>
        <AppModal v-if="saying" :title="t('You cannot serve?', 'Hutaweza kuhudumu?')" @close="saying = null"><form class="d-grid gap-3" @submit.prevent="sayNo"><FormField name="reason" :form="no" :label="t('Reason (only those who make the roster see it)', 'Sababu (wapangaji wa zamu tu wanaiona)')" maxlength="200" /><button class="btn btn-primary" :disabled="no.sending">{{ t('Send', 'Tuma') }}</button></form></AppModal>
    </div>
</template>

<style scoped>
h3 { font-size: 1.25rem; margin: 0 0 .3rem; overflow-wrap: anywhere; } .mine { display: grid; gap: 1rem; } .mine article { padding: 1rem 1.1rem; border-radius: .8rem; background: var(--c-card); border: 1px solid var(--c-line); } .mine .wait { background: var(--c-note); }
.days { display: grid; gap: 1rem; } @media (min-width: 700px) { .days, .mine { grid-template-columns: repeat(2, minmax(0, 1fr)); } } @media (min-width: 1300px) { .days { grid-template-columns: repeat(3, minmax(0, 1fr)); } } .on { color: var(--t-act); }
.duty { display: flex; align-items: center; gap: .5rem; padding: .5rem 0; border-top: 1px solid var(--bs-border-color); } .duty > div { flex: 1; min-width: 0; overflow-wrap: anywhere; } .duty small, .duty b, .duty .small { display: block; } .duty small { color: var(--t-dim); } .off { width: 40px; height: 40px; border: 0; background: none; font-size: 1.5rem; line-height: 1; color: var(--t-bad); }
</style>

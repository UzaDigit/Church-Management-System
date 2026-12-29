<script setup>
import { ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { act, ask, store, useForm, usePage } from '../store';
import Icon from '../components/Icon.vue';
import { MENTOR_ENDS, WAYS, options } from '../labels';
import { date, t, today, weekday } from '../i18n';
/** One's own mentor, and the people one disciples. Both see every meeting; only the mentor writes. */
const page = usePage('mentors', { mentor: null, asked: false, disciples: [], past: [] });
const after = async (promise) => { if (await promise) page.reload(); };
const wish = (on) => after(act('POST', 'mentors/ask', { on }));
const wa = (p) => `https://wa.me/${p.phone.replace(/\D/g, '')}`;
// ---- a meeting
const writing = ref(null); const form = useForm({});   // { pair, id }
const write = (pair, m = null) => { form.reset({ met_on: m?.met_on ?? today(), way: m?.way ?? 'person', topic: m?.topic ?? '', prayer: m?.prayer ?? '', next_step: m?.next_step ?? '', next_on: pair.next_on && pair.next_on >= today() ? pair.next_on : null }); writing.value = { pair, id: m?.id }; };
// From the home page or the page of the office: the window to write opens at once.
const route = useRoute(); const router = useRouter();
watch(() => page.ready && route.query.record, (id) => { const p = id && page.data.disciples.find((x) => x.id === Number(id)); if (p) { write(p); router.replace({ query: {} }); } }, { immediate: true });
const save = async () => { const { pair, id } = writing.value; form.data.next_on ||= null; if (await (id ? form.send('PUT', `mentors/${pair.id}/meetings/${id}`) : form.send('POST', `mentors/${pair.id}/meetings`))) { writing.value = null; page.reload(); } };
const drop = async (pair, m) => { if (await ask(t('Remove this meeting?', 'Uondoe mkutano huu?'))) after(act('DELETE', `mentors/${pair.id}/meetings/${m.id}`)); };
const day = ref(null); const next = useForm({ next_on: null });
const saveDay = async () => { next.data.next_on ||= null; if (await next.send('PUT', `mentors/${day.value.id}/next`)) { day.value = null; page.reload(); } };
const ending = ref(null); const end = useForm({ why: 'grown' });
const finish = async () => { if (await end.send('POST', `mentors/${ending.value.id}/end`)) { ending.value = null; page.reload(); } };
const more = ref({});
const shown = (p) => (more.value[p.id] ? p.meetings : p.meetings.slice(0, 3));
</script>

<template>
    <div class="d-grid gap-4">
        <div><h1 class="mb-1">{{ t('One-to-one discipleship', 'Ulezi wa kiroho') }}</h1><p class="text-secondary mb-0">{{ t('Every person has someone who walks with them, and then walks with another.', 'Kila mtu ana wa kutembea naye, kisha naye anatembea na mwingine.') }}</p></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <section v-if="page.ready"><h2 class="h4">{{ t('My mentor', 'Mlezi wangu') }}</h2>
            <div v-if="!page.data.mentor" class="ask"><Icon name="people" :size="30" /><div><template v-if="page.data.asked"><b>{{ t('Your request is with KDTC.', 'Ombi lako liko KDTC.') }}</b><p class="mb-0">{{ t('You will be told when someone has been chosen to walk with you.', 'Utajulishwa ukichaguliwa mtu wa kutembea nawe.') }}</p></template><template v-else><b>{{ t('You have no mentor yet.', 'Bado huna mlezi.') }}</b><p class="mb-0">{{ t('Ask for one. You will meet, read the Word and pray together.', 'Omba upewe. Mtakutana, mtasoma Neno na kuomba pamoja.') }}</p></template></div><button class="btn" :class="page.data.asked ? 'btn-outline-primary' : 'btn-primary'" :disabled="store.busy" @click="wish(!page.data.asked)">{{ page.data.asked ? t('Take the request back', 'Ondoa ombi') : t('Ask for a mentor', 'Omba mlezi') }}</button></div></section>

        <section v-for="g in [{ mine: false, rows: page.data.mentor ? [page.data.mentor] : [] }, { mine: true, rows: page.data.disciples }].filter((x) => x.rows.length || x.mine)" v-show="page.ready" :key="g.mine">
            <h2 v-if="g.mine" class="h4">{{ t('Those I disciple', 'Ninaowalea') }}<span v-if="g.rows.length" class="text-secondary"> ({{ g.rows.length }})</span></h2>
            <p v-if="g.mine && !g.rows.length" class="text-secondary mb-0">{{ t('Nobody yet. KDTC gives you a person, and you are told.', 'Bado hakuna. KDTC itakupa mtu, nawe utajulishwa.') }}</p>
            <div class="pairs"><article v-for="p in g.rows" :key="p.id" class="card"><div class="card-body">
                <div class="top"><Avatar :src="p.photo" :name="p.name" :size="54" /><div class="who"><h3>{{ p.name }}</h3><div class="text-secondary">{{ t('Since ', 'Tangu ') }}{{ date(p.started_on) }} <span v-if="p.quiet" class="badge b-no">{{ t('Not met for long', 'Muda mrefu bila kukutana') }}</span></div></div></div>
                <div class="d-flex flex-wrap gap-2 my-3"><a class="btn btn-sm btn-outline-primary" :href="`tel:${p.phone}`">{{ t('Call', 'Piga simu') }}</a><a class="btn btn-sm btn-outline-primary" :href="wa(p)" target="_blank" rel="noopener"><Icon name="whatsapp" class="me-1" />WhatsApp</a><template v-if="g.mine"><button class="btn btn-sm btn-primary" @click="write(p)">{{ t('Record a meeting', 'Rekodi mkutano') }}</button><button class="btn btn-sm btn-outline-primary" @click="next.reset({ next_on: p.next_on }); day = p">{{ t('Next day', 'Siku ijayo') }}</button></template></div>
                <p v-if="p.young && g.mine" class="young">{{ t('This person is under 18. Meet where others can see you, and let the parent or guardian know each time.', 'Mtu huyu ana chini ya miaka 18. Kutaneni mahali penye watu, na mzazi au mlezi wake ajulishwe kila mara.') }}</p>
                <div v-if="p.next_on || p.next_step" class="next"><div v-if="p.next_on">{{ t('Next meeting', 'Mkutano ujao') }}<b>{{ weekday(p.next_on) }}, {{ date(p.next_on) }}</b></div><div v-if="p.next_step">{{ t('Next step', 'Hatua inayofuata') }}<b>{{ p.next_step }}</b></div></div>
                <ol v-if="p.meetings.length" class="walk"><li v-for="m in shown(p)" :key="m.id"><div class="small text-secondary">{{ date(m.met_on) }} · {{ WAYS[m.way]() }}</div><b>{{ m.topic }}</b><p v-if="m.prayer" class="words mb-0"><span class="text-secondary">{{ t('Prayer: ', 'Maombi: ') }}</span>{{ m.prayer }}</p><p v-if="m.next_step" class="mb-0"><span class="text-secondary">{{ t('Step: ', 'Hatua: ') }}</span>{{ m.next_step }}</p><div v-if="g.mine" class="d-flex gap-3"><button class="btn btn-link btn-sm p-0" @click="write(p, m)">{{ t('Edit', 'Hariri') }}</button><button class="btn btn-link btn-sm p-0 text-danger" @click="drop(p, m)">{{ t('Remove', 'Ondoa') }}</button></div></li></ol>
                <p v-else class="text-secondary mb-0">{{ g.mine ? t('Nothing recorded yet. After you meet, press “Record a meeting” and write what you talked about, the prayer points and the next step. Only the two of you see the prayer points.', 'Bado hakuna kilichorekodiwa. Mkikutana, bonyeza “Rekodi mkutano” uandike mliyozungumza, mambo ya kuombea na hatua inayofuata. Mambo ya kuombea mnayaona ninyi wawili tu.') : t('Your meetings will appear here.', 'Mikutano yenu itaonekana hapa.') }}</p>
                <div class="d-flex flex-wrap gap-3"><button v-if="p.meetings.length > 3" class="btn btn-link px-0" @click="more = { ...more, [p.id]: !more[p.id] }">{{ more[p.id] ? t('Show fewer', 'Punguza') : t(`Show all ${p.meetings.length}`, `Onyesha yote ${p.meetings.length}`) }}</button><button v-if="g.mine" class="btn btn-link px-0 ms-auto" @click="end.reset({ why: 'grown' }); ending = p">{{ t('End this walk', 'Maliza ulezi') }}</button></div>
            </div></article></div>
        </section>
        <section v-if="page.data.past.length"><h2 class="h4">{{ t('Those I discipled before', 'Niliowalea awali') }}</h2><div class="card"><div class="card-body"><div v-for="p in page.data.past" :key="p.id" class="list-row"><b>{{ p.name }}</b><span class="text-secondary">{{ date(p.ended_on) }} · {{ MENTOR_ENDS[p.ended_why]?.() }}</span></div></div></div></section>

        <AppModal v-if="writing" :title="t('Meeting with ', 'Mkutano na ') + writing.pair.name" @close="writing = null"><form class="d-grid gap-3" @submit.prevent="save"><div class="row g-3"><div class="col-6"><FormField name="met_on" type="date" :form="form" :label="t('Day', 'Siku')" :max="today()" required /></div><div class="col-6"><FormField name="way" :form="form" :label="t('How', 'Kwa njia gani')" :options="options(WAYS)" /></div></div><FormField name="topic" :form="form" :label="t('What you talked about', 'Mliyozungumza')" maxlength="190" required /><FormField name="prayer" type="textarea" :form="form" :label="t('Prayer points', 'Mambo ya kuombea')" maxlength="1500" :hint="t('Only the two of you see these.', 'Ninyi wawili tu ndio mnaoyaona.')" /><FormField name="next_step" :form="form" :label="t('Next step for them', 'Hatua yake inayofuata')" maxlength="300" /><FormField name="next_on" type="date" :form="form" :label="t('You meet next on', 'Mtakutana tena tarehe')" :min="today()" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <AppModal v-if="day" :title="t('Next meeting with ', 'Mkutano ujao na ') + day.name" @close="day = null"><form class="d-grid gap-3" @submit.prevent="saveDay"><FormField name="next_on" type="date" :form="next" :label="t('Day', 'Siku')" :min="today()" :hint="t('Both of you are reminded.', 'Nyote wawili mtakumbushwa.')" /><button class="btn btn-primary" :disabled="next.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <AppModal v-if="ending" :title="t('End the walk with ', 'Maliza ulezi wa ') + ending.name" @close="ending = null"><form class="d-grid gap-3" @submit.prevent="finish"><FormField name="why" :form="end" :label="t('Why', 'Sababu')" :options="options(MENTOR_ENDS).filter((o) => o.value !== 'changed')" /><p class="text-secondary mb-0">{{ t('What you recorded stays with KDTC. KDTC is told.', 'Mliyorekodi yanabaki. KDTC itajulishwa.') }}</p><button class="btn btn-primary" :disabled="end.sending">{{ t('End', 'Maliza') }}</button></form></AppModal>
    </div>
</template>

<style scoped>
.ask { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; background: var(--c-note); border-radius: .8rem; padding: 1.1rem 1.2rem; } .ask > div { flex: 1 1 220px; }
.pairs { display: grid; gap: 1.2rem; } @media (min-width: 1100px) { .pairs { grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); } } .pairs .card { max-width: 760px; }
.top { display: flex; gap: .9rem; align-items: center; } .who { min-width: 0; } h3 { font-size: 1.35rem; margin: 0; overflow-wrap: anywhere; } .young { background: var(--c-note); border-radius: .5rem; padding: .6rem .8rem; }
.next { display: grid; gap: .6rem; border-left: 4px solid var(--k-gold); padding: .1rem 0 .1rem .9rem; margin-bottom: 1rem; } .next b { display: block; font-size: 1.1rem; overflow-wrap: anywhere; } @media (min-width: 560px) { .next { grid-template-columns: 1fr 1fr; } }
.walk { list-style: none; margin: 0; padding: 0; } .walk li { border-top: 1px solid var(--bs-border-color); padding: .7rem 0; overflow-wrap: anywhere; }
</style>

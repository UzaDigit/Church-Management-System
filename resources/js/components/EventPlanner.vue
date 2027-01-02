<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, can, department, me, store, useForm } from '../store';
import { date, named, t, today, tr, weekday } from '../i18n';
import ProgrammeFields from './ProgrammeFields.vue';
import ActivityRow from './ActivityRow.vue';
import LessonRow from './LessonRow.vue';
import EventCalendar from './EventCalendar.vue';
/** The calendar and the list of events, and for those who may: add, edit, repeat and remove. manage: as a tool of work, without the questions to the member. */
defineProps({ manage: Boolean });
const saved = (() => { try { return localStorage.getItem('kdtc-events'); } catch { return null; } })();
const route = useRoute(); const event = Number(route.query.event) || undefined;
const view = ref(!event && saved === 'list' ? 'list' : 'calendar');
watch(view, (v) => { try { localStorage.setItem('kdtc-events', v); } catch { /* private mode */ } });
const kind = ref('all'); const past = ref(false); const shown = ref(3); const open = ref(false); const editing = ref(null);
watch([past, kind], () => { shown.value = 3; });
// Events, each on its own date, and the lessons of the classes, on one calendar.
const KINDS = computed(() => [['all', t('All', 'Yote')], ['event', t('Events', 'Matukio')], ['class', t('Classes', 'Madarasa')]]);
const every = computed(() => [...store.state.activities.map((a) => ({ ...a, kind: 'event', key: `e${a.id}` })), ...store.state.lessons.map((l) => ({ ...l, kind: 'class', key: `c${l.id}`, upcoming: l.starts_on >= today() }))].sort((a, b) => a.starts_on.localeCompare(b.starts_on) || (a.start_time ?? '').localeCompare(b.start_time ?? '')));
const rows = computed(() => every.value.filter((a) => kind.value === 'all' || a.kind === kind.value));
const months = computed(() => { const list = rows.value.filter((a) => a.upcoming !== past.value); if (past.value) list.reverse(); return Object.entries(list.reduce((o, a) => { (o[a.starts_on.slice(0, 7)] ??= []).push(a); return o; }, {})); });
const blank = (day) => ({ title: '', title_en: '', topic: null, study_class_id: null, repeat_until: null, details: '', details_en: '', starts_on: day ?? today(), ends_on: null, start_time: '16:30', month_only: false, meeting_url: '', department_id: me.value.department_id ?? store.state.departments[0]?.id, is_public: !!can.value.activitiesAll, about: '', about_en: '', coordinator: '', coordinator_phone: '', image: null, no_image: false, image_en: null, no_image_en: false });
const form = useForm(blank());
const depts = computed(() => (can.value.activitiesAll || department(me.value.department_id)?.kind === 'programmes' ? store.state.departments : store.state.departments.filter((d) => d.id === me.value.department_id)));
const add = (day) => { editing.value = null; shared.value = null; form.reset(blank(day)); open.value = true; };
if (route.query.new && can.value.activities) add();
const en = (a, k) => (a[`${k}_en`] === a[`${k}_sw`] ? '' : a[`${k}_en`] ?? '');
const shift = (day, n) => { const d = new Date(`${day}T12:00:00Z`); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
/** The same topic on another day: the Thursday after it, online, is offered first. Its words and pictures come from the first day. */
const shared = ref(null);   // words, coordinator and pictures of the first day
const pull = async (topic, own = {}) => {
    let x; try { x = await api('GET', `activities/topic/${topic}`); } catch { return; }
    if (form.data.topic !== topic) return;
    shared.value = x; const both = { about_sw: own.about_sw ?? x.about_sw, about_en: own.about_en ?? x.about_en };
    Object.assign(form.data, { about: both.about_sw ?? '', about_en: en(both, 'about'), coordinator: own.coordinator ?? x.coordinator ?? '', coordinator_phone: own.coordinator_phone ?? x.coordinator_phone ?? '' });
};
const pictures = computed(() => { const s = form.data.topic ? shared.value : null; return { picture_sw: editing.value?.picture_sw ?? s?.picture_sw, picture_en: editing.value?.picture_en ?? s?.picture_en, lent: s }; });
const again = (x) => {
    const lesson = x.kind === 'class'; const online = [...store.state.activities].reverse().find((a) => a.meeting_url);
    add(shift(x.starts_on, (4 - new Date(`${x.starts_on}T12:00:00Z`).getUTCDay() + 7) % 7 || 7));
    Object.assign(form.data, { topic: `${lesson ? 'class' : 'event'}-${x.id}`, title: lesson ? `${x.title_sw}, ${x.details_sw}` : x.title_sw, title_en: lesson ? `${x.title_en}, ${x.details_en}` : en(x, 'title'), details: 'Mtandaoni', details_en: 'Online', start_time: '20:30', meeting_url: online?.meeting_url ?? '', department_id: x.department_id ?? form.data.department_id });
    pull(form.data.topic);
};
/** Whose topic the open form shares. */
const from = computed(() => { const [k, id] = (form.data.topic ?? '').split('-'); const x = (k === 'class' ? store.state.lessons : store.state.activities).find((a) => a.id === Number(id)); return x && `${k === 'class' ? named(x) : tr(x, 'title')}, ${weekday(x.starts_on)} ${date(x.starts_on)}`; });
// Classes a programme may lead to, asked for when the form first opens.
const classes = ref([]); watch(open, async (o) => { if (o && !classes.value.length) try { classes.value = (await api('GET', 'public/classes')).classes; } catch { /* the field stays away */ } });
const fresh = () => Object.assign(form.data, { topic: null, title: '', title_en: '', about: '', about_en: '', coordinator: '', coordinator_phone: '' });
const edit = (a) => { editing.value = a; shared.value = null; form.reset({ title: a.title_sw, title_en: en(a, 'title'), topic: a.topic, study_class_id: a.study_class_id ?? null, repeat_until: null, details: a.details_sw ?? '', details_en: en(a, 'details'), starts_on: a.starts_on, ends_on: a.ends_on, start_time: a.start_time, month_only: a.month_only, meeting_url: a.meeting_url ?? '', department_id: a.department_id, is_public: a.is_public, about: a.about_sw ?? '', about_en: en(a, 'about'), coordinator: a.coordinator ?? '', coordinator_phone: a.coordinator_phone ?? '', image: null, no_image: false, image_en: null, no_image_en: false }); open.value = true; if (a.topic) pull(a.topic, a); };
const send = async () => {
    for (const k of ['title_en', 'details_en', 'about_en', 'repeat_until', 'ends_on', 'start_time', 'meeting_url', 'about', 'coordinator', 'coordinator_phone']) form.data[k] ||= null;
    if (await form.send(editing.value ? 'PUT' : 'POST', editing.value ? `activities/${editing.value.id}` : 'activities')) open.value = false;
};
</script>

<template>
    <div class="d-grid gap-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><slot /><button v-if="can.activities" class="btn btn-primary align-self-start" @click="add()">{{ t('Add event', 'Ongeza tukio') }}</button></div>
        <div class="d-flex flex-wrap gap-2"><button v-for="[k, l] in [['calendar', t('Calendar', 'Kalenda')], ['list', t('List', 'Orodha')]]" :key="k" class="btn" :class="view === k ? 'btn-dark' : 'btn-outline-primary'" :aria-pressed="view === k" @click="view = k">{{ l }}</button>
</div>
        <div class="kinds" role="group" :aria-label="t('Kind of event', 'Aina ya tukio')"><button v-for="[k, l] in KINDS" :key="k" type="button" :class="k" :aria-pressed="kind === k" @click="kind = k"><i v-if="k !== 'all'"></i>{{ l }}</button></div>

        <EventCalendar v-if="view === 'calendar'" :rows="rows" :can-add="can.activities" :event="event" :manage="manage" @add="add" @edit="edit" @repeat="again" />
        <template v-else>
            <ul class="nav nav-pills gap-2"><li v-for="p in [false, true]" :key="p"><button class="btn btn-sm" :class="past === p ? 'btn-dark' : 'btn-outline-primary'" @click="past = p">{{ p ? t('Past', 'Yaliyopita') : t('Coming up', 'Yanayokuja') }}</button></li></ul>
            <div v-for="[m, list] in months.slice(0, shown)" :key="m" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ date(m + '-01', true) }}</h2><template v-for="a in list" :key="a.key"><LessonRow v-if="a.kind === 'class'" :lesson="a" :can-repeat="can.activities" @repeat="again(a)" /><ActivityRow v-else :activity="a" :manage="manage" @edit="edit(a)" @repeat="again(a)" /></template></div></div>
            <button v-if="months.length > shown" class="btn btn-outline-primary" @click="shown += 3">{{ t('Show more months', 'Onyesha miezi zaidi') }}</button>
            <p v-if="!months.length" class="text-secondary mb-0">{{ t('Nothing here yet.', 'Bado hakuna kitu hapa.') }}</p>
        </template>

        <AppModal v-if="open" :title="editing ? t('Edit event', 'Hariri tukio') : t('Add event', 'Ongeza tukio')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send">
            <div v-if="form.data.topic" class="same"><div>{{ t('The same topic as', 'Mada ileile ya') }} <b>{{ from ?? t('an earlier day', 'siku iliyopita') }}</b><span class="d-block small">{{ t('Everything of that day is filled in below: words, coordinator and pictures. Change only what is different.', 'Kila kitu cha siku hiyo kimejazwa hapa chini: maelezo, mratibu na picha. Badili kilicho tofauti tu.') }}</span></div><button type="button" class="btn btn-sm btn-outline-primary" @click="fresh">{{ t('Use a different topic', 'Weka mada tofauti') }}</button></div>
            <FormField name="title" :form="form" :label="t('Topic or name, in Swahili', 'Mada au jina, kwa Kiswahili')" maxlength="190" required /><FormField name="title_en" :form="form" :label="t('In English (optional)', 'Kwa Kiingereza (si lazima)')" maxlength="190" />
            <FormField name="details" :form="form" :label="t('Place or short words, in Swahili', 'Mahali au maneno mafupi, kwa Kiswahili')" :placeholder="t('e.g. Kituoni or Mtandaoni', 'mf. Kituoni au Mtandaoni')" maxlength="2000" /><FormField name="details_en" :form="form" :label="t('In English (optional)', 'Kwa Kiingereza (si lazima)')" maxlength="2000" />
            <div v-if="editing?.weekly" class="d-grid gap-2"><p class="small text-secondary mb-0">{{ t('This is a weekly session on ', 'Hiki ni kipindi cha kila wiki, tarehe ') + date(editing.starts_on) }}. {{ t('To move it, remove it and add an event on the new day.', 'Kukihamisha, kiondoe kisha ongeza tukio siku mpya.') }}</p></div>
            <template v-else><div class="row g-3"><div class="col-6"><FormField name="starts_on" type="date" :form="form" :label="t('Date', 'Tarehe')" required /></div><div v-if="!form.data.month_only" class="col-6"><FormField name="ends_on" type="date" :form="form" :label="t('Last day (if longer)', 'Siku ya mwisho (zikizidi moja)')" :min="form.data.starts_on" /></div></div>
                <FormField name="month_only" type="checkbox" :form="form" :label="t('Only the month is known so far', 'Mwezi tu ndio unajulikana kwa sasa')" /></template>
            <FormField v-if="!form.data.month_only" name="start_time" type="time" :form="form" :label="t('Time', 'Muda')" />
            <FormField v-if="!editing && !form.data.month_only && !form.data.ends_on" name="repeat_until" type="date" :form="form" :min="shift(form.data.starts_on || today(), 7)" :max="shift(form.data.starts_on || today(), 365)" :label="t('Repeat every week until (only if it repeats)', 'Rudia kila wiki hadi (kama linajirudia tu)')" :hint="t('Leave it empty for one day only.', 'Acha wazi kama ni la siku moja tu.')" />
            <FormField v-if="!form.data.month_only" name="meeting_url" type="url" :form="form" :label="t('Online meeting link (optional)', 'Link ya mkutano wa mtandaoni (si lazima)')" placeholder="https://meet.google.com/…" :hint="editing?.weekly_link ? t('Empty: the link of the weekly session is used.', 'Ukiacha wazi: itatumika link ya kipindi cha kila wiki.') : t('Zoom, Google Meet, YouTube Live… Members see the button when the time comes.', 'Zoom, Google Meet, YouTube Live… Wanachama wataona kitufe muda ukifika.')" />
            <FormField name="department_id" :form="form" :label="t('Department', 'Idara')" :options="depts.map((d) => ({ value: d.id, label: tr(d) }))" required />
            <FormField v-if="!editing?.weekly" name="is_public" type="checkbox" :form="form" :label="t('Show on the public page', 'Onyesha kwenye ukurasa wa umma')" /><p v-if="!editing?.weekly" class="form-text mt-n2 mb-0">{{ t('In its week it appears there by itself, under This week. Untick it for a meeting of leaders only.', 'Wiki yake ikifika litaonekana huko lenyewe, kwenye Wiki hii. Ondoa alama kama ni kikao cha viongozi tu.') }}</p>
            <template v-if="form.data.is_public && !editing?.weekly"><FormField name="about" type="textarea" rows="4" :form="form" :label="t('Full description, in Swahili', 'Maelezo kamili, kwa Kiswahili')" :hint="t('What it is about and who it suits. Visitors read it under Read more.', 'Inahusu nini na inamfaa nani. Wageni wataisoma kwenye Soma zaidi.')" maxlength="12000" /><FormField name="about_en" type="textarea" rows="4" :form="form" :label="t('In English (optional)', 'Kwa Kiingereza (si lazima)')" maxlength="12000" /><ProgrammeFields :form="form" :now="pictures" />
                <FormField v-if="classes.length" name="study_class_id" :form="form" :label="t('Class of this programme (optional)', 'Darasa la programu hii (si lazima)')" :empty="t('No class', 'Haina darasa')" :options="classes.map((c) => ({ value: c.id, label: named(c) }))" :hint="t('Read more will show a button that takes visitors to this class to enrol.', 'Soma zaidi itaonyesha kitufe kinachompeleka mgeni kwenye darasa hili ajiunge.')" /></template>
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button>
        </form></AppModal>
    </div>
</template>

<style scoped>
.same { display: grid; gap: .6rem; justify-items: start; padding: .8rem 1rem; border-radius: .6rem; background: var(--c-note); } .kinds { display: flex; flex-wrap: wrap; gap: .4rem; } .kinds button { display: inline-flex; align-items: center; gap: .45rem; min-height: 44px; padding: .2rem .9rem; border: 1px solid var(--c-line); border-radius: 2rem; background: var(--c-card); color: inherit; font: inherit; font-weight: 700; } .kinds [aria-pressed='true'] { background: var(--k-teal); border-color: var(--k-teal); color: var(--k-cream); }
.kinds i { width: 10px; height: 10px; border-radius: 50%; background: var(--k-act); } .kinds .class i { background: #6a4fa3; border-radius: 2px; } .kinds [aria-pressed='true'] i { outline: 2px solid var(--k-cream); }
@media (max-width: 575px) { .kinds { flex-wrap: nowrap; gap: .3rem; } .kinds button { flex: 1 1 auto; justify-content: center; padding-inline: .45rem; gap: .3rem; font-size: .92rem; white-space: nowrap; } }
@media (min-width: 992px) and (hover: hover) and (pointer: fine) { .kinds button { min-height: 36px; } }
</style>

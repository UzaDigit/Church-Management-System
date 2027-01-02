<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { can, department, me, store, useForm } from '../store';
import { date, named, t, today, tr, weekday } from '../i18n';
import ProgrammeFields from '../components/ProgrammeFields.vue';
import ActivityRow from '../components/ActivityRow.vue';
import LessonRow from '../components/LessonRow.vue';
import WeeklyEvents from '../components/WeeklyEvents.vue';
import EventCalendar from '../components/EventCalendar.vue';
const saved = (() => { try { return localStorage.getItem('kdtc-events'); } catch { return null; } })();
const route = useRoute(); const event = Number(route.query.event) || undefined;
const view = ref(!event && saved === 'list' ? 'list' : 'calendar');
watch(view, (v) => { try { localStorage.setItem('kdtc-events', v); } catch { /* private mode */ } });
const kind = ref('all'); const past = ref(false); const shown = ref(3); const open = ref(false); const editing = ref(null);
watch([past, kind], () => { shown.value = 3; });
// Events, and the lessons of the classes, on one calendar. kind: weekly, special or class.
const KINDS = computed(() => [['all', t('All', 'Yote')], ['weekly', t('Every week', 'Kila wiki')], ['class', t('Classes', 'Madarasa')], ['special', t('Special', 'Maalum')]]);
const every = computed(() => [...store.state.activities.map((a) => ({ ...a, kind: a.weekly ? 'weekly' : 'special', key: `e${a.id}` })), ...store.state.lessons.map((l) => ({ ...l, kind: 'class', key: `c${l.id}`, upcoming: l.starts_on >= today() }))].sort((a, b) => a.starts_on.localeCompare(b.starts_on) || (a.start_time ?? '').localeCompare(b.start_time ?? '')));
const rows = computed(() => every.value.filter((a) => kind.value === 'all' || a.kind === kind.value));
const weeklies = ref(null);
const months = computed(() => { const list = rows.value.filter((a) => a.upcoming !== past.value); if (past.value) list.reverse(); return Object.entries(list.reduce((o, a) => { (o[a.starts_on.slice(0, 7)] ??= []).push(a); return o; }, {})); });
const blank = (day) => ({ title: '', title_en: '', topic_of: null, details: '', starts_on: day ?? today(), ends_on: null, start_time: '16:30', month_only: false, meeting_url: '', department_id: me.value.department_id ?? store.state.departments[0]?.id, is_public: !!can.value.activitiesAll, about: '', coordinator: '', coordinator_phone: '', image: null, no_image: false, image_en: null, no_image_en: false });
const form = useForm(blank());
const depts = computed(() => (can.value.activitiesAll || department(me.value.department_id)?.kind === 'programmes' ? store.state.departments : store.state.departments.filter((d) => d.id === me.value.department_id)));
const add = (day) => { editing.value = null; form.reset(blank(day)); open.value = true; };
if (route.query.new && can.value.activities) add();
const edit = (a) => { editing.value = a; form.reset({ title: a.title_sw, title_en: a.title_en === a.title_sw ? '' : a.title_en, topic_of: a.topic_day ? a.topic_of ?? a.topic ?? (a.of_sw ? 'own' : null) : null, details: tr(a, 'details'), starts_on: a.starts_on, ends_on: a.ends_on, start_time: a.start_time, month_only: a.month_only, meeting_url: a.meeting_url ?? '', department_id: a.department_id, is_public: a.is_public, about: tr(a, 'about') || '', coordinator: a.coordinator ?? '', coordinator_phone: a.coordinator_phone ?? '', image: null, no_image: false, image_en: null, no_image_en: false }); open.value = true; };
// Thursday online repeats Sunday: what there is to choose from on that day, or another topic just for this one.
const topics = computed(() => { const d = editing.value?.topic_day; return !d ? [] : [...store.state.activities.filter((a) => a.starts_on === d && !a.month_only && (a.weekly || a.is_public)).map((a) => ({ value: `event-${a.id}`, label: tr(a, 'title') })), ...store.state.lessons.filter((l) => l.starts_on === d).map((l) => ({ value: `class-${l.id}`, label: `${named(l)}, ${tr(l, 'details')}` }))].map((x) => ({ ...x, label: t('Same: ', 'Ileile: ') + x.label })).concat({ value: 'own', label: t('A different topic…', 'Mada tofauti…') }); });
const same = computed(() => !!editing.value?.topic_day && form.data.topic_of !== 'own');
watch(() => form.data.topic_of, (v, old) => { const a = editing.value; if (v === 'own' && old !== 'own' && a?.topic && a.topic_of !== 'own') { form.data.title = ''; form.data.title_en = ''; } });
const send = async () => {
    for (const k of ['title_en', 'topic_of', 'ends_on', 'start_time', 'meeting_url', 'about', 'coordinator', 'coordinator_phone']) form.data[k] ||= null;
    if (same.value) { form.data.title = editing.value.title_sw; form.data.title_en = null; }
    if (await form.send(editing.value ? 'PUT' : 'POST', editing.value ? `activities/${editing.value.id}` : 'activities')) open.value = false;
};
</script>

<template>
    <div class="d-grid gap-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Events calendar', 'Kalenda ya matukio') }}</h1><button v-if="can.activities" class="btn btn-primary" @click="add()">{{ t('Add event', 'Ongeza tukio') }}</button></div>
        <div class="d-flex flex-wrap gap-2"><button v-for="[k, l] in [['calendar', t('Calendar', 'Kalenda')], ['list', t('List', 'Orodha')]]" :key="k" class="btn" :class="view === k ? 'btn-dark' : 'btn-outline-primary'" :aria-pressed="view === k" @click="view = k">{{ l }}</button>
</div>
        <div class="kinds" role="group" :aria-label="t('Kind of event', 'Aina ya tukio')"><button v-for="[k, l] in KINDS" :key="k" type="button" :class="k" :aria-pressed="kind === k" @click="kind = k"><i v-if="k !== 'all'"></i>{{ l }}</button></div>

        <EventCalendar v-if="view === 'calendar'" :rows="rows" :can-add="can.activities" :event="event" @add="add" @edit="edit" />
        <template v-else>
            <ul class="nav nav-pills gap-2"><li v-for="p in [false, true]" :key="p"><button class="btn btn-sm" :class="past === p ? 'btn-dark' : 'btn-outline-primary'" @click="past = p">{{ p ? t('Past', 'Yaliyopita') : t('Coming up', 'Yanayokuja') }}</button></li></ul>
            <div v-for="[m, list] in months.slice(0, shown)" :key="m" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ date(m + '-01', true) }}</h2><template v-for="a in list" :key="a.key"><LessonRow v-if="a.kind === 'class'" :lesson="a" /><ActivityRow v-else :activity="a" @edit="edit(a)" /></template></div></div>
            <button v-if="months.length > shown" class="btn btn-outline-primary" @click="shown += 3">{{ t('Show more months', 'Onyesha miezi zaidi') }}</button>
            <p v-if="!months.length" class="text-secondary mb-0">{{ t('Nothing here yet.', 'Bado hakuna kitu hapa.') }}</p>
        </template>

        <WeeklyEvents v-if="can.admin" ref="weeklies" />

        <AppModal v-if="open" :title="editing ? t('Edit event', 'Hariri tukio') : t('Add event', 'Ongeza tukio')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send">
            <FormField v-if="editing?.topic_day" name="topic_of" :form="form" :label="t('Topic of this day', 'Mada ya siku hii')" :empty="topics.length > 1 ? undefined : t('Nothing is on the calendar for that day', 'Hakuna kitu kwenye kalenda siku hiyo')" :options="topics" :hint="t('From ', 'Kutoka ') + `${weekday(editing.topic_day)} ${date(editing.topic_day)}`" />
            <template v-if="!same"><FormField name="title" :form="form" :label="t('Name in Swahili', 'Jina kwa Kiswahili')" maxlength="190" required /><FormField name="title_en" :form="form" :label="t('Name in English (optional)', 'Jina kwa Kiingereza (si lazima)')" maxlength="190" /></template><FormField name="details" type="textarea" :form="form" :label="t('Short description', 'Maelezo mafupi')" rows="2" />
            <div v-if="editing?.weekly" class="d-grid gap-2"><p class="small text-secondary mb-0">{{ t('This is a weekly session on ', 'Hiki ni kipindi cha kila wiki, tarehe ') + date(editing.starts_on) }}. {{ t('To move it, remove it and add an event on the new day.', 'Kukihamisha, kiondoe kisha ongeza tukio siku mpya.') }}</p><button v-if="can.admin" type="button" class="btn btn-sm btn-outline-primary justify-self-start" @click="open = false; weeklies.open(editing.session)">{{ t('Change every week instead', 'Badili wiki zote badala ya hii') }}</button></div>
            <template v-else><div class="row g-3"><div class="col-6"><FormField name="starts_on" type="date" :form="form" :label="t('Date', 'Tarehe')" required /></div><div v-if="!form.data.month_only" class="col-6"><FormField name="ends_on" type="date" :form="form" :label="t('Last day (if longer)', 'Siku ya mwisho (zikizidi moja)')" :min="form.data.starts_on" /></div></div>
                <FormField name="month_only" type="checkbox" :form="form" :label="t('Only the month is known so far', 'Mwezi tu ndio unajulikana kwa sasa')" /></template>
            <FormField v-if="!form.data.month_only" name="start_time" type="time" :form="form" :label="t('Time', 'Muda')" />
            <FormField v-if="!form.data.month_only" name="meeting_url" type="url" :form="form" :label="t('Online meeting link (optional)', 'Link ya mkutano wa mtandaoni (si lazima)')" placeholder="https://meet.google.com/…" :hint="editing?.weekly_link ? t('Empty: the link of the weekly session is used.', 'Ukiacha wazi: itatumika link ya kipindi cha kila wiki.') : t('Zoom, Google Meet, YouTube Live… Members see the button when the time comes.', 'Zoom, Google Meet, YouTube Live… Wanachama wataona kitufe muda ukifika.')" />
            <FormField name="department_id" :form="form" :label="t('Department', 'Idara')" :options="depts.map((d) => ({ value: d.id, label: tr(d) }))" required />
            <FormField v-if="!editing?.weekly" name="is_public" type="checkbox" :form="form" :label="t('Show on the public page', 'Onyesha kwenye ukurasa wa umma')" /><p v-if="!editing?.weekly" class="form-text mt-n2 mb-0">{{ t('In its week it appears there by itself, under This week. Untick it for a meeting of leaders only.', 'Wiki yake ikifika litaonekana huko lenyewe, kwenye Wiki hii. Ondoa alama kama ni kikao cha viongozi tu.') }}</p>
            <template v-if="editing?.weekly ? editing.topic_day && !same : form.data.is_public"><FormField name="about" type="textarea" rows="5" :form="form" :label="t('Full description', 'Maelezo kamili')" :hint="t('What it is about and who it suits. Visitors read it under Read more.', 'Inahusu nini na inamfaa nani. Wageni wataisoma kwenye Soma zaidi.')" maxlength="12000" /><ProgrammeFields :form="form" :now="editing" /></template>
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button>
        </form></AppModal>
    </div>
</template>

<style scoped>
.justify-self-start { justify-self: start; } .kinds { display: flex; flex-wrap: wrap; gap: .4rem; } .kinds button { display: inline-flex; align-items: center; gap: .45rem; min-height: 44px; padding: .2rem .9rem; border: 1px solid var(--c-line); border-radius: 2rem; background: var(--c-card); color: inherit; font: inherit; font-weight: 700; } .kinds [aria-pressed='true'] { background: var(--k-teal); border-color: var(--k-teal); color: var(--k-cream); }
.kinds i { width: 10px; height: 10px; border-radius: 50%; background: var(--k-act); } .kinds .special i { background: #c98000; border-radius: 1px; transform: rotate(45deg); } .kinds .class i { background: #6a4fa3; border-radius: 2px; } .kinds [aria-pressed='true'] i { outline: 2px solid var(--k-cream); }
@media (max-width: 575px) { .kinds { flex-wrap: nowrap; gap: .3rem; } .kinds button { flex: 1 1 auto; justify-content: center; padding-inline: .45rem; gap: .3rem; font-size: .92rem; white-space: nowrap; } }
@media (min-width: 992px) and (hover: hover) and (pointer: fine) { .kinds button { min-height: 36px; } }
</style>

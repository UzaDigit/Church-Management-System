<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { can, department, me, store, useForm } from '../store';
import { date, t, today, tr } from '../i18n';
import ProgrammeFields from '../components/ProgrammeFields.vue';
import ActivityRow from '../components/ActivityRow.vue';
import EventCalendar from '../components/EventCalendar.vue';
const saved = (() => { try { return localStorage.getItem('kdtc-events'); } catch { return null; } })();
const route = useRoute(); const event = Number(route.query.event) || undefined;
const view = ref(!event && saved === 'list' ? 'list' : 'calendar');
watch(view, (v) => { try { localStorage.setItem('kdtc-events', v); } catch { /* private mode */ } });
const special = ref(false); const past = ref(false); const shown = ref(3); const open = ref(false); const editing = ref(null);
watch([past, special], () => { shown.value = 3; });
const rows = computed(() => store.state.activities.filter((a) => !special.value || !a.weekly));
const months = computed(() => { const list = rows.value.filter((a) => a.upcoming !== past.value); if (past.value) list.reverse(); return Object.entries(list.reduce((o, a) => { (o[a.starts_on.slice(0, 7)] ??= []).push(a); return o; }, {})); });
const blank = (day) => ({ title: '', details: '', starts_on: day ?? today(), ends_on: null, start_time: '16:30', month_only: false, meeting_url: '', department_id: me.value.department_id ?? store.state.departments[0]?.id, is_public: false, about: '', coordinator: '', coordinator_phone: '', image: null, no_image: false });
const form = useForm(blank());
const depts = computed(() => (can.value.activitiesAll || department(me.value.department_id)?.kind === 'programmes' ? store.state.departments : store.state.departments.filter((d) => d.id === me.value.department_id)));
const add = (day) => { editing.value = null; form.reset(blank(day)); open.value = true; };
if (route.query.new && can.value.activities) add();
const edit = (a) => { editing.value = a; form.reset({ title: tr(a, 'title'), details: tr(a, 'details'), starts_on: a.starts_on, ends_on: a.ends_on, start_time: a.start_time, month_only: a.month_only, meeting_url: a.meeting_url ?? '', department_id: a.department_id, is_public: a.is_public, about: tr(a, 'about') || '', coordinator: a.coordinator ?? '', coordinator_phone: a.coordinator_phone ?? '', image: null, no_image: false }); open.value = true; };
const send = async () => {
    for (const k of ['ends_on', 'start_time', 'meeting_url', 'about', 'coordinator', 'coordinator_phone']) form.data[k] ||= null;
    if (await form.send(editing.value ? 'PUT' : 'POST', editing.value ? `activities/${editing.value.id}` : 'activities')) open.value = false;
};
</script>

<template>
    <div class="d-grid gap-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Events calendar', 'Kalenda ya matukio') }}</h1><button v-if="can.activities" class="btn btn-primary" @click="add()">{{ t('Add event', 'Ongeza tukio') }}</button></div>
        <div class="d-flex flex-wrap gap-2"><button v-for="[k, l] in [['calendar', t('Calendar', 'Kalenda')], ['list', t('List', 'Orodha')]]" :key="k" class="btn" :class="view === k ? 'btn-dark' : 'btn-outline-primary'" :aria-pressed="view === k" @click="view = k">{{ l }}</button>
            <div class="form-check align-self-center ms-1"><input id="only-special" v-model="special" type="checkbox" class="form-check-input"><label for="only-special" class="form-check-label">{{ t('Special events only', 'Matukio maalum tu') }}</label></div></div>

        <EventCalendar v-if="view === 'calendar'" :rows="rows" :can-add="can.activities" :event="event" @add="add" @edit="edit" />
        <template v-else>
            <ul class="nav nav-pills gap-2"><li v-for="p in [false, true]" :key="p"><button class="btn btn-sm" :class="past === p ? 'btn-dark' : 'btn-outline-primary'" @click="past = p">{{ p ? t('Past', 'Yaliyopita') : t('Coming up', 'Yanayokuja') }}</button></li></ul>
            <div v-for="[m, list] in months.slice(0, shown)" :key="m" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ date(m + '-01', true) }}</h2><ActivityRow v-for="a in list" :key="a.id" :activity="a" @edit="edit(a)" /></div></div>
            <button v-if="months.length > shown" class="btn btn-outline-primary" @click="shown += 3">{{ t('Show more months', 'Onyesha miezi zaidi') }}</button>
            <p v-if="!months.length" class="text-secondary mb-0">{{ t('Nothing here yet.', 'Bado hakuna kitu hapa.') }}</p>
        </template>

        <AppModal v-if="open" :title="editing ? t('Edit event', 'Hariri tukio') : t('Add event', 'Ongeza tukio')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send">
            <FormField name="title" :form="form" :label="t('Name', 'Jina')" required /><FormField name="details" type="textarea" :form="form" :label="t('Short description', 'Maelezo mafupi')" rows="2" />
            <p v-if="editing?.weekly" class="small text-secondary mb-0">{{ t('This is a weekly session on ', 'Hiki ni kipindi cha kila wiki, tarehe ') + date(editing.starts_on) }}. {{ t('To move it, remove it and add an event on the new day.', 'Kukihamisha, kiondoe kisha ongeza tukio siku mpya.') }}</p>
            <template v-else><div class="row g-3"><div class="col-6"><FormField name="starts_on" type="date" :form="form" :label="t('Date', 'Tarehe')" required /></div><div v-if="!form.data.month_only" class="col-6"><FormField name="ends_on" type="date" :form="form" :label="t('Last day (if longer)', 'Siku ya mwisho (zikizidi moja)')" :min="form.data.starts_on" /></div></div>
                <FormField name="month_only" type="checkbox" :form="form" :label="t('Only the month is known so far', 'Mwezi tu ndio unajulikana kwa sasa')" /></template>
            <FormField v-if="!form.data.month_only" name="start_time" type="time" :form="form" :label="t('Time', 'Muda')" />
            <FormField v-if="!form.data.month_only" name="meeting_url" type="url" :form="form" :label="t('Online meeting link (optional)', 'Link ya mkutano wa mtandaoni (si lazima)')" placeholder="https://meet.google.com/…" :hint="editing?.weekly_link ? t('Empty: the link of the weekly session is used.', 'Ukiacha wazi: itatumika link ya kipindi cha kila wiki.') : t('Zoom, Google Meet, YouTube Live… Members see the button when the time comes.', 'Zoom, Google Meet, YouTube Live… Wanachama wataona kitufe muda ukifika.')" />
            <FormField name="department_id" :form="form" :label="t('Department', 'Idara')" :options="depts.map((d) => ({ value: d.id, label: tr(d) }))" required />
            <FormField name="is_public" type="checkbox" :form="form" :label="t('Show on the public page', 'Onyesha kwenye ukurasa wa umma')" />
            <template v-if="form.data.is_public"><FormField name="about" type="textarea" rows="5" :form="form" :label="t('Full description', 'Maelezo kamili')" :hint="t('What it is about and who it suits. Visitors read it under Read more.', 'Inahusu nini na inamfaa nani. Wageni wataisoma kwenye Soma zaidi.')" maxlength="12000" /><ProgrammeFields :form="form" :now="editing?.picture" /></template>
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button>
        </form></AppModal>
    </div>
</template>

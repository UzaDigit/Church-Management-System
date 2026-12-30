<script setup>
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { act, ask, can, department, me, store, useForm, usePage } from '../store';
import { inside, useDates } from '../dates';
import { date, t, today, tr } from '../i18n';
const page = usePage('tasks', []);
const open = ref(!!useRoute().query.new && can.value.staff);
const depts = computed(() => (can.value.admin ? store.state.departments : store.state.departments.filter((d) => d.id === me.value.department_id)));
const form = useForm({ title: '', details: '', department_id: me.value.department_id ?? store.state.departments[0]?.id, assigned_to: null, due_on: null });
const team = computed(() => (can.value.admin ? store.state.members.filter((u) => u.status === 'active') : store.state.team ?? []));
const dates = useDates(); const groups = computed(() => [{ title: t('To do', 'Za kufanya'), rows: page.data.filter((x) => !x.done_on) }, { title: t('Finished', 'Zilizokamilika'), done: true, rows: page.data.filter((x) => x.done_on && inside(dates.value, x.done_on)).slice(0, dates.value.from ? 300 : 30) }]);
const start = (x) => { form.reset(x ? { id: x.id, title: x.title, details: x.details, department_id: x.department_id, assigned_to: x.assigned_to, due_on: x.due_on } : undefined); open.value = true; };
const send = async () => { if (await (form.data.id ? form.send('PUT', `tasks/${form.data.id}`) : form.send('POST', 'tasks'))) { open.value = false; page.reload(); } };
const finish = async (x) => { await act('POST', `tasks/${x.id}/finish`, { done: !x.done_on }); page.reload(); };
const remove = async (x) => { if (await ask(t('Remove this task?', 'Uondoe kazi hii?'))) { await act('DELETE', `tasks/${x.id}`); page.reload(); } };
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Tasks', 'Kazi') }}</h1><button v-if="can.staff && depts.length" class="btn btn-primary" @click="start()">{{ t('Give a task', 'Toa kazi') }}</button></div>
        <div v-for="g in groups" :key="g.title" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ g.title }}</h2><DateRange v-if="g.done" v-model="dates" class="mb-2" /><div v-for="x in g.rows" :key="x.id" class="list-row"><div><b>{{ x.title }}</b> <span v-if="!x.done_on && x.due_on && x.due_on < today()" class="badge b-no">{{ t('Late', 'Imechelewa') }}</span><div class="small text-secondary">{{ [tr(department(x.department_id)), x.assignee ?? t('nobody yet', 'bado hakuna mtu'), x.done_on ? t('finished ', 'imekamilika ') + date(x.done_on) : x.due_on && t('by ', 'kabla ya ') + date(x.due_on)].filter(Boolean).join(' · ') }}</div><div class="small words">{{ x.details }}</div></div><div class="d-flex flex-wrap gap-2"><button v-if="x.mine || x.can_manage" class="btn btn-sm" :class="x.done_on ? 'btn-outline-primary' : 'btn-primary'" :disabled="store.busy" @click="finish(x)">{{ x.done_on ? t('Reopen', 'Fungua tena') : t('Finished', 'Nimemaliza') }}</button><button v-if="x.can_manage && !x.done_on" class="btn btn-sm btn-outline-primary" @click="start(x)">{{ x.assignee ? t('Change', 'Badili') : t('Give to someone', 'Mpe mtu') }}</button><button v-if="x.can_manage" class="btn btn-sm btn-outline-danger" @click="remove(x)">{{ t('Remove', 'Ondoa') }}</button></div></div><p v-if="page.ready && !g.rows.length" class="text-secondary mb-0">{{ t('None.', 'Hakuna.') }}</p></div></div>
        <AppModal v-if="open" :title="form.data.id ? t('Change the task', 'Badili kazi') : t('Give a task', 'Toa kazi')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="title" :form="form" :label="t('Task', 'Kazi')" required /><FormField name="details" type="textarea" :form="form" :label="t('Details', 'Maelezo')" /><FormField name="department_id" :form="form" :label="t('Department', 'Idara')" :options="depts.map((d) => ({ value: d.id, label: tr(d) }))" /><FormField name="assigned_to" :form="form" :label="t('Given to', 'Anayepewa')" :empty="t('Nobody yet', 'Bado')" :options="team.map((p) => ({ value: p.id, label: p.name }))" /><FormField name="due_on" type="date" :form="form" :label="t('Finish by', 'Ikamilike kabla ya')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>
</template>

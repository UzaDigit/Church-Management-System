<script setup>
import { computed, ref } from 'vue';
import { can, me, store, useForm, usePage } from '../store';
import { date, t, today, tr } from '../i18n';
import Certificate from '../components/Certificate.vue';
const page = usePage('classes', { lessons: [], my_weeks: [], classes: [] });
const editing = ref(false); const picking = ref(null); const marking = ref(null); const cert = ref(null); const q = ref('');
const form = useForm({ id: null, name: '', centre_id: null, teacher_id: null, starts_on: today(), is_open: true });
const pick = useForm({ ids: [] }); const mark = useForm({ week: 1, ids: [] });
const edit = (c) => { form.reset(c ? { id: c.id, name: c.name, centre_id: c.centre_id, teacher_id: c.teacher_id, starts_on: c.starts_on, is_open: c.is_open } : undefined); editing.value = true; };
const save = async () => { if (await (form.data.id ? form.send('PUT', `classes/${form.data.id}`) : form.send('POST', 'classes'))) { editing.value = false; page.reload(); } };
const openPick = (c) => { q.value = ''; pick.reset({ ids: c.students.map((s) => s.id) }); picking.value = c; };
const savePick = async () => { if (await pick.send('PUT', `classes/${picking.value.id}/students`)) { picking.value = null; page.reload(); } };
const setWeek = (w) => { mark.data.week = w; mark.data.ids = marking.value.students.filter((s) => s.weeks.includes(w)).map((s) => s.id); };
const openMark = (c) => { marking.value = c; mark.reset(); setWeek(Math.min(10, 1 + Math.max(0, ...c.students.flatMap((s) => s.weeks)))); };
const saveMark = async () => { if (await mark.send('PUT', `classes/${marking.value.id}/week`)) { marking.value = null; page.reload(); } };
const people = computed(() => (store.state.people ?? []).filter((p) => p.name.toLowerCase().includes(q.value.toLowerCase())));
const centre = (id) => store.state.centres.find((c) => c.id === id)?.name;
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Classes', 'Madarasa') }}</h1><button v-if="can.classes" class="btn btn-primary" @click="edit()">{{ t('Open a class', 'Fungua darasa') }}</button></div>
        <p v-if="page.problem" class="text-danger">{{ page.problem }}</p>
        <div v-for="c in page.data.classes" :key="c.id" class="card"><div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="card-title mb-1">{{ c.name }} <span v-if="!c.is_open" class="badge b-plain">{{ t('Finished', 'Limemalizika') }}</span></h2><div class="text-secondary">{{ [centre(c.centre_id), c.teacher && t('Teacher: ', 'Mwalimu: ') + c.teacher, t('starts ', 'linaanza ') + date(c.starts_on), c.count + ' ' + t('students', 'wanafunzi')].filter(Boolean).join(' · ') }}</div></div>
                <div v-if="c.can_teach" class="d-flex flex-wrap gap-2"><button v-if="c.students.length" class="btn btn-sm btn-primary" @click="openMark(c)">{{ t('Mark a week', 'Weka alama za wiki') }}</button><template v-if="can.classes"><button class="btn btn-sm btn-outline-primary" @click="openPick(c)">{{ t('Students', 'Wanafunzi') }}</button><button class="btn btn-sm btn-outline-primary" @click="edit(c)">{{ t('Edit', 'Hariri') }}</button></template></div></div>
            <div v-if="c.can_teach" class="mt-3"><div v-for="s in c.students" :key="s.id" class="list-row"><div><b>{{ s.name }}</b><div class="dots"><i v-for="n in 10" :key="n" :class="{ on: s.weeks.includes(n) }" :title="t('Week ', 'Wiki ') + n">{{ n }}</i></div></div><button v-if="s.completed_on" class="btn btn-sm btn-gold" @click="cert = s">{{ t('Certificate', 'Cheti') }}</button></div><p v-if="!c.students.length" class="text-secondary mb-0">{{ t('Add students to begin.', 'Ongeza wanafunzi ili kuanza.') }}</p></div>
        </div></div>
        <div class="card"><div class="card-body"><div class="d-flex justify-content-between gap-2 mb-3"><h2 class="card-title mb-0">{{ t('Purpose Discovery Journey, ten weeks', 'Safari ya Kugundua Kusudi, wiki kumi') }}</h2><button v-if="me.completed_on" class="btn btn-sm btn-gold" @click="cert = me">{{ t('My certificate', 'Cheti changu') }}</button></div>
            <div v-for="l in page.data.lessons" :key="l.week" class="list-row"><div><b>{{ t('Week', 'Wiki') }} {{ l.week }}: {{ tr(l, 'title') }}</b><div class="small text-secondary">{{ l.verse }}</div></div><span v-if="page.data.my_weeks.includes(l.week)" class="badge b-ok">{{ t('Completed', 'Umemaliza') }}</span></div></div></div>

        <AppModal v-if="editing" :title="form.data.id ? t('Edit class', 'Hariri darasa') : t('Open a class', 'Fungua darasa')" @close="editing = false"><form class="d-grid gap-3" @submit.prevent="save"><FormField name="name" :form="form" :label="t('Class name', 'Jina la darasa')" required /><FormField name="teacher_id" :form="form" :label="t('Teacher', 'Mwalimu')" :empty="t('Not chosen', 'Hajachaguliwa')" :options="store.state.people.map((p) => ({ value: p.id, label: p.name }))" /><FormField v-if="store.state.centres.length" name="centre_id" :form="form" :label="t('Centre', 'Kituo')" :empty="t('Main centre', 'Kituo kikuu')" :options="store.state.centres.map((c) => ({ value: c.id, label: c.name }))" /><FormField name="starts_on" type="date" :form="form" :label="t('Starts on', 'Linaanza')" required /><FormField name="is_open" type="checkbox" :form="form" :label="t('Class is running', 'Darasa linaendelea')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <AppModal v-if="picking" :title="t('Students of ', 'Wanafunzi wa ') + picking.name" @close="picking = null"><form @submit.prevent="savePick"><label class="form-label" for="sq">{{ t('Search', 'Tafuta') }}</label><input id="sq" v-model="q" type="search" class="form-control mb-2"><div v-for="p in people" :key="p.id" class="form-check py-1"><input :id="'s' + p.id" v-model="pick.data.ids" type="checkbox" class="form-check-input" :value="p.id"><label :for="'s' + p.id" class="form-check-label">{{ p.name }}</label></div><p v-if="pick.problem" class="text-danger">{{ pick.problem }}</p><button class="btn btn-primary mt-3" :disabled="pick.sending">{{ t('Save', 'Hifadhi') }} ({{ pick.data.ids.length }})</button></form></AppModal>
        <AppModal v-if="marking" :title="t('Who completed this week?', 'Nani amemaliza wiki hii?')" @close="marking = null"><form @submit.prevent="saveMark"><label class="form-label" for="wk">{{ t('Week', 'Wiki') }}</label><select id="wk" class="form-select mb-3" :value="mark.data.week" @change="setWeek(+$event.target.value)"><option v-for="l in page.data.lessons" :key="l.week" :value="l.week">{{ l.week }}. {{ tr(l, 'title') }}</option></select><div v-for="s in marking.students" :key="s.id" class="form-check py-1"><input :id="'m' + s.id" v-model="mark.data.ids" type="checkbox" class="form-check-input" :value="s.id"><label :for="'m' + s.id" class="form-check-label">{{ s.name }}</label></div><p v-if="mark.problem" class="text-danger">{{ mark.problem }}</p><button class="btn btn-primary mt-3" :disabled="mark.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <Certificate v-if="cert" :person="cert" @close="cert = null" />
    </div>
</template>

<style scoped>.dots { display: flex; gap: 3px; margin-top: 4px; } .dots i { width: 24px; text-align: center; border-radius: 4px; background: #e6ebe1; font-style: normal; font-size: .85rem; font-weight: 700; } .dots .on { background: var(--k-gold); }</style>

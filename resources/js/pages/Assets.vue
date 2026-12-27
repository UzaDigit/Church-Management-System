<script setup>
import { computed, ref } from 'vue';
import { act, ask, can, department, store, useForm, usePage } from '../store';
import { word, choices } from '../labels';
import { money, t, tr } from '../i18n';
const page = usePage('assets', []);
const open = ref(false);
const form = useForm({ id: null, name: '', quantity: 1, condition: 'good', department_id: null, value: null, note: '' });
const edit = (a) => { form.reset(a ? { ...a } : undefined); open.value = true; };
const save = async () => { if (await (form.data.id ? form.send('PUT', `assets/${form.data.id}`) : form.send('POST', 'assets'))) { open.value = false; page.reload(); } };
const remove = async () => { if (await ask(t('Remove this from the list?', 'Uondoe hii kwenye orodha?'))) { await act('DELETE', `assets/${form.data.id}`); open.value = false; page.reload(); } };
const total = computed(() => page.data.reduce((s, a) => s + (a.value ?? 0), 0));
const badge = { good: 'b-ok', repair: 'b-wait', broken: 'b-no' };
</script>

<template>
    <div class="d-grid gap-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Property', 'Mali za KDTC') }}</h1><button v-if="can.assets" class="btn btn-primary" @click="edit()">{{ t('Add item', 'Ongeza mali') }}</button></div>
        <p class="text-secondary mb-0">{{ page.data.length }} {{ t('kinds of items', 'aina za mali') }} · {{ t('recorded value', 'thamani iliyorekodiwa') }} <b class="num">{{ money(total) }}</b></p>
        <div class="card"><div class="card-body"><div v-for="a in page.data" :key="a.id" class="list-row"><div><b>{{ a.name }}</b> × {{ a.quantity }}<div class="small text-secondary">{{ [a.department_id && tr(department(a.department_id)), a.value && money(a.value), a.note].filter(Boolean).join(' · ') }}</div></div><span class="badge" :class="badge[a.condition] ?? 'b-plain'">{{ word('conditions', a.condition) }}</span><button v-if="can.assets" class="btn btn-sm btn-outline-primary" @click="edit(a)">{{ t('Edit', 'Hariri') }}</button></div><p v-if="page.ready && !page.data.length" class="text-secondary mb-0">{{ t('List chairs, sound equipment, cameras and other property here.', 'Orodhesha viti, vyombo vya sauti, kamera na mali nyingine hapa.') }}</p></div></div>
        <AppModal v-if="open" :title="t('Property', 'Mali')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="save"><FormField name="name" :form="form" :label="t('Name', 'Jina')" required /><div class="row g-3"><div class="col-6"><FormField name="quantity" type="number" min="0" :form="form" :label="t('Quantity', 'Idadi')" required /></div><div class="col-6"><FormField name="condition" :form="form" :label="t('Condition', 'Hali')" :options="choices('conditions', form.data.condition)" /></div></div><FormField name="department_id" :form="form" :empty="t('None', 'Hakuna')" :label="t('Kept by', 'Inatunzwa na')" :options="store.state.departments.map((d) => ({ value: d.id, label: tr(d) }))" /><FormField name="value" type="number" min="0" :form="form" :label="t('Total value (TZS, optional)', 'Thamani yote (TZS, si lazima)')" /><FormField name="note" :form="form" :label="t('Note', 'Maelezo')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><div class="d-flex gap-2"><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button><button v-if="form.data.id" type="button" class="btn btn-outline-danger" @click="remove">{{ t('Remove', 'Ondoa') }}</button></div></form></AppModal>
    </div>
</template>

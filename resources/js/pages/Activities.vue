<script setup>
import { computed, ref } from 'vue';
import { can, department, me, store, useForm } from '../store';
import { t, today, tr } from '../i18n';
import ActivityRow from '../components/ActivityRow.vue';
const past = ref(false);
const open = ref(false);
const rows = computed(() => { const list = store.state.activities.filter((a) => a.upcoming !== past.value); return past.value ? list.reverse() : list; });
const blank = () => ({ title: '', details: '', starts_on: today(), start_time: '16:30', department_id: me.value.department_id ?? store.state.departments[0]?.id, is_public: false });
const form = useForm(blank());
const depts = computed(() => (can.value.admin || department(me.value.department_id)?.kind === 'programmes' ? store.state.departments : store.state.departments.filter((d) => d.id === me.value.department_id)));
const send = async () => { if (await form.send('POST', 'activities')) open.value = false; };
</script>

<template>
    <div class="d-grid gap-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Activities', 'Shughuli') }}</h1><button v-if="can.activities" class="btn btn-primary" @click="form.reset(blank()); open = true">{{ t('Add activity', 'Ongeza shughuli') }}</button></div>
        <ul class="nav nav-pills gap-2"><li v-for="p in [false, true]" :key="p"><button class="btn btn-sm" :class="past === p ? 'btn-dark' : 'btn-outline-primary'" @click="past = p">{{ p ? t('Past', 'Yaliyopita') : t('Coming up', 'Yanayokuja') }}</button></li></ul>
        <div class="card"><div class="card-body"><ActivityRow v-for="a in rows" :key="a.id" :activity="a" /><p v-if="!rows.length" class="text-secondary mb-0">{{ t('Nothing here yet.', 'Bado hakuna kitu hapa.') }}</p></div></div>
        <AppModal v-if="open" :title="t('Add activity', 'Ongeza shughuli')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send">
            <FormField name="title" :form="form" :label="t('Name', 'Jina')" required /><FormField name="details" type="textarea" :form="form" :label="t('Details', 'Maelezo')" />
            <div class="row g-3"><div class="col-6"><FormField name="starts_on" type="date" :form="form" :label="t('Date', 'Tarehe')" required /></div><div class="col-6"><FormField name="start_time" type="time" :form="form" :label="t('Time', 'Muda')" /></div></div>
            <FormField name="department_id" :form="form" :label="t('Department', 'Idara')" :options="depts.map((d) => ({ value: d.id, label: tr(d) }))" required />
            <FormField name="is_public" type="checkbox" :form="form" :label="t('Show on the public page', 'Onyesha kwenye ukurasa wa umma')" />
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button>
        </form></AppModal>
    </div>
</template>

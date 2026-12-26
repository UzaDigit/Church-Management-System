<script setup>
import { ref } from 'vue';
import { store, useForm } from '../store';
import { clock, dayName, money, t, tr } from '../i18n';
const fundOpen = ref(false); const session = ref(null);
const form = useForm({ id: null, name_sw: '', name_en: '', goal: null, is_open: true, is_campaign: false });
const time = useForm({ start_time: '' });
const edit = (f) => { form.reset(f ? { id: f.id, name_sw: f.name_sw, name_en: f.name_en, goal: f.goal || null, is_open: f.is_open, is_campaign: f.is_campaign } : undefined); fundOpen.value = true; };
const save = async () => { if (await (form.data.id ? form.send('PUT', `funds/${form.data.id}`) : form.send('POST', 'funds'))) fundOpen.value = false; };
const editTime = (w) => { time.reset({ start_time: w.start_time }); session.value = w; };
const saveTime = async () => { if (await time.send('PUT', `weekly/${session.value.id}`)) session.value = null; };
</script>

<template>
    <div class="d-grid gap-4"><h1>{{ t('System setup', 'Mipangilio') }}</h1><div class="row g-4">
        <div class="col-xl-6"><div class="card"><div class="card-body"><div class="d-flex justify-content-between gap-2 mb-3"><h2 class="card-title mb-0">{{ t('Contribution funds', 'Mifuko ya michango') }}</h2><button class="btn btn-sm btn-primary" @click="edit()">{{ t('Add fund', 'Ongeza mfuko') }}</button></div><div v-for="f in store.state.funds" :key="f.id" class="list-row"><div><b>{{ tr(f) }}</b><div class="small text-secondary">{{ [f.goal ? t('Goal ', 'Lengo ') + money(f.goal) : t('No goal', 'Hakuna lengo'), f.is_campaign && t('on the public page', 'kwenye ukurasa wa umma'), !f.is_open && t('closed', 'umefungwa')].filter(Boolean).join(' · ') }}</div></div><button class="btn btn-sm btn-outline-primary" @click="edit(f)">{{ t('Edit', 'Hariri') }}</button></div></div></div></div>
        <div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Weekly sessions', 'Vipindi vya kila wiki') }}</h2><div v-for="w in store.state.weekly" :key="w.id" class="list-row"><div><b>{{ tr(w, 'title') }}</b><div class="small text-secondary">{{ dayName(w.weekday) }}, {{ clock(w.start_time) }}</div></div><button class="btn btn-sm btn-outline-primary" @click="editTime(w)">{{ t('Change time', 'Badili muda') }}</button></div></div></div></div></div>
        <AppModal v-if="fundOpen" :title="t('Fund', 'Mfuko')" @close="fundOpen = false"><form class="d-grid gap-3" @submit.prevent="save"><FormField name="name_sw" :form="form" :label="t('Name in Swahili', 'Jina kwa Kiswahili')" required /><FormField name="name_en" :form="form" :label="t('Name in English', 'Jina kwa Kiingereza')" /><FormField name="goal" type="number" min="0" :form="form" :label="t('Goal (TZS, optional)', 'Lengo (TZS, si lazima)')" /><FormField name="is_campaign" type="checkbox" :form="form" :label="t('Show progress on the public page', 'Onyesha maendeleo kwenye ukurasa wa umma')" /><FormField name="is_open" type="checkbox" :form="form" :label="t('Open for contributions', 'Umefunguliwa kwa michango')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <AppModal v-if="session" :title="tr(session, 'title')" @close="session = null"><form class="d-grid gap-3" @submit.prevent="saveTime"><FormField name="start_time" type="time" :form="time" :label="t('Start time (24-hour)', 'Muda wa kuanza (mfumo wa saa 24)')" :hint="time.data.start_time ? clock(time.data.start_time) : ''" required /><button class="btn btn-primary" :disabled="time.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>
</template>

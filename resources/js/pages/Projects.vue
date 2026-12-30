<script setup>
import { ref } from 'vue';
import { can, department, fund, store, useForm } from '../store';
import { word, choices } from '../labels';
import RowActions from '../components/RowActions.vue';
import { date, money, t, tr } from '../i18n';
import { OUT } from '../charts';
const open = ref(false); const shown = ref(null);
const form = useForm({ id: null, name_sw: '', name_en: '', nature: choices('natures')[0]?.value, fund_id: store.state.funds[0]?.id, budget: null, starts_on: null, ends_on: null, is_open: true });
const edit = (p) => { form.reset(p ? Object.fromEntries(['id', 'name_sw', 'name_en', 'nature', 'fund_id', 'budget', 'starts_on', 'ends_on', 'is_open'].map((k) => [k, k === 'budget' ? p[k] || null : p[k]])) : undefined); open.value = true; };
const save = async () => { if (await (form.data.id ? form.send('PUT', `projects/${form.data.id}`) : form.send('POST', 'projects'))) open.value = false; };
const posted = (p) => store.state.expenses.filter((e) => e.project_id === p.id);
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Projects', 'Miradi') }}</h1><button v-if="can.projects" class="btn btn-primary" @click="edit()">{{ t('Open a project', 'Fungua mradi') }}</button></div>
        <p class="text-secondary mb-0">{{ t('Every expense is posted to an open project. Running costs go to Operations.', 'Kila matumizi yanawekwa kwenye mradi uliofunguliwa. Gharama za kawaida zinaingia kwenye Uendeshaji.') }}</p>
        <div class="row g-4"><div v-for="p in store.state.projects" :key="p.id" class="col-xl-6"><div class="card h-100"><div class="card-body">
            <div class="d-flex justify-content-between gap-2"><div><h2 class="card-title mb-1">{{ tr(p) }}</h2><span class="badge b-plain">{{ word('natures', p.nature) }}</span> <span v-if="!p.is_open" class="badge b-no">{{ t('Closed', 'Umefungwa') }}</span></div><button v-if="can.projects && !can.admin" class="btn btn-sm btn-outline-primary" @click="edit(p)">{{ t('Edit', 'Hariri') }}</button></div>
            <div class="small text-secondary mt-2">{{ t('Uses', 'Unatumia') }} {{ tr(fund(p.fund_id)) }}<template v-if="p.starts_on || p.ends_on"> · {{ date(p.starts_on) }} – {{ date(p.ends_on) }}</template></div>
            <div class="d-flex flex-wrap justify-content-between mt-3"><span>{{ t('Spent', 'Imetumika') }} <b class="num">{{ money(p.spent) }}</b></span><span v-if="p.budget" class="text-secondary num">{{ t('budget', 'bajeti') }} {{ money(p.budget) }}</span></div>
            <div v-if="p.budget" class="progress mt-1"><div class="progress-bar" :style="{ width: Math.min(100, (p.spent / p.budget) * 100) + '%', background: OUT }"></div></div>
            <div v-if="p.approved + p.requested" class="small text-secondary mt-1">{{ t('Not yet paid', 'Hazijalipwa') }}: {{ money(p.approved + p.requested) }}</div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3"><button v-if="posted(p).length" class="btn btn-sm btn-outline-primary" @click="shown = p">{{ t('See expenses', 'Ona matumizi') }} ({{ posted(p).length }})</button><RowActions v-if="can.admin" kind="projects" :id="p.id" :name="tr(p)" :open="p.is_open" @edit="edit(p)" /></div>
        </div></div></div></div>
        <AppModal v-if="shown" :title="tr(shown)" @close="shown = null"><div v-for="e in posted(shown)" :key="e.id" class="list-row"><div><b>{{ e.description }}</b><div class="small text-secondary">{{ date(e.paid_on ?? e.requested_on) }} · {{ tr(department(e.department_id)) }}</div></div><b class="num">{{ money(e.amount) }}</b><StatusBadge :status="e.status" /></div></AppModal>
        <AppModal v-if="open" :title="form.data.id ? t('Edit project', 'Hariri mradi') : t('Open a project', 'Fungua mradi')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="save"><FormField name="name_sw" :form="form" :label="t('Name in Swahili', 'Jina kwa Kiswahili')" required /><FormField name="name_en" :form="form" :label="t('Name in English', 'Jina kwa Kiingereza')" /><div class="row g-3"><div class="col-sm-6"><FormField name="nature" :form="form" :label="t('Nature of project', 'Aina ya mradi')" :options="choices('natures', form.data.nature)" /><RouterLink v-if="can.admin" class="small" :to="{ name: 'setup', query: { part: 'money' } }">{{ t('Change this list', 'Badili orodha hii') }}</RouterLink></div><div class="col-sm-6"><FormField name="fund_id" :form="form" :label="t('Money comes from', 'Fedha zinatoka')" :options="store.state.funds.map((f) => ({ value: f.id, label: tr(f) }))" /></div></div><FormField name="budget" type="number" min="0" :form="form" :label="t('Budget (TZS, optional)', 'Bajeti (TZS, si lazima)')" /><div class="row g-3"><div class="col-6"><FormField name="starts_on" type="date" :form="form" :label="t('Starts', 'Unaanza')" /></div><div class="col-6"><FormField name="ends_on" type="date" :form="form" :label="t('Ends', 'Unaisha')" /></div></div><FormField name="is_open" type="checkbox" :form="form" :label="t('Open for expenses', 'Umefunguliwa kwa matumizi')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>
</template>

<script setup>
import Reach from '../components/Reach.vue';
import RowActions from '../components/RowActions.vue';
import { computed, ref } from 'vue';
import { can, department, me, store, useForm } from '../store';
import { POSITIONS } from '../labels';
import { money, t, tr } from '../i18n';
import ActivityRow from '../components/ActivityRow.vue';
import Announcements from '../components/Announcements.vue';
const order = { leader: 0, assistant: 1, member: 2 };
const depts = computed(() => (can.value.admin ? store.state.departments : [department(me.value.department_id)].filter(Boolean)));
const team = (d) => (can.value.admin ? store.state.members.filter((u) => u.status === 'active' && u.department_id === d.id) : [...store.state.team]).sort((a, b) => order[a.position] - order[b.position]);
const spent = (d) => store.state.expenses.filter((e) => e.department_id === d.id && e.status === 'paid').reduce((s, e) => s + e.amount, 0);
const activities = computed(() => store.state.activities.filter((a) => a.upcoming && a.department_id === me.value.department_id).slice(0, 4));
const open = ref(false); const form = useForm({ id: null, name_sw: '', name_en: '' });
const edit = (d) => { form.reset({ id: d?.id ?? null, name_sw: d?.name_sw ?? '', name_en: d?.name_en ?? '' }); open.value = true; };
const save = async () => { if (await (form.data.id ? form.send('PUT', `departments/${form.data.id}`) : form.send('POST', 'departments'))) open.value = false; };
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ can.admin ? t('Departments', 'Idara') : tr(depts[0]) || t('My department', 'Idara yangu') }}</h1><button v-if="can.admin" class="btn btn-primary" @click="edit()">{{ t('Add department', 'Ongeza idara') }}</button></div>
        <p v-if="!depts.length">{{ t('You have no department yet. Ask an administrator to add you.', 'Bado huna idara. Mwombe msimamizi akuongeze.') }}</p>
        <div class="row g-4"><div v-for="d in depts" :key="d.id" class="col-xl-6"><div class="card h-100"><div class="card-body"><div class="d-flex justify-content-between gap-2 mb-2"><h2 class="card-title">{{ can.admin ? tr(d) : t('Team', 'Timu') }}</h2><RowActions v-if="can.admin" kind="departments" :id="d.id" :name="tr(d)" @edit="edit(d)" /></div>
            <div v-for="u in team(d)" :key="u.id" class="list-row"><div><b>{{ u.name }}</b><div class="small text-secondary">{{ POSITIONS[u.position]() }} · {{ u.phone }}</div></div><Reach :phone="u.phone" :name="u.name" round /></div><p v-if="!team(d).length" class="text-secondary">{{ t('No one yet. Assign people under Members.', 'Bado hakuna mtu. Wapange kwenye Wanachama.') }}</p>
            <div class="list-row"><span class="text-secondary">{{ t('Spent so far', 'Matumizi hadi sasa') }}</span><b class="num">{{ money(spent(d)) }}</b></div></div></div></div>
            <template v-if="!can.admin"><div class="col-xl-6"><Announcements can-post /></div><div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Department activities', 'Shughuli za idara') }}</h2><ActivityRow v-for="a in activities" :key="a.id" :activity="a" /><p v-if="!activities.length" class="text-secondary mb-0">{{ t('None planned.', 'Hakuna iliyopangwa.') }}</p></div></div></div></template></div>
        <AppModal v-if="open" :title="t('Department', 'Idara')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="save"><FormField name="name_sw" :form="form" :label="t('Name in Swahili', 'Jina kwa Kiswahili')" required /><FormField name="name_en" :form="form" :label="t('Name in English', 'Jina kwa Kiingereza')" /><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>
</template>

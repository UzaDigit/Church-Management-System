<script setup>
import { computed, ref } from 'vue';
import { can, useForm, usePage } from '../store';
import { CARE, options } from '../labels';
import { date, t } from '../i18n';
const page = usePage('care', { follow_ups: [], absent: [], people: [] });
const open = ref(false); const closing = ref(null);
const form = useForm({ user_id: null, reason: 'visit', note: '', assigned_to: null }); const end = useForm({ outcome: '' });
const start = (id = null, reason = 'visit') => { form.reset({ user_id: id, reason, note: '', assigned_to: null }); open.value = true; };
const send = async () => { if (await form.send('POST', 'care')) { open.value = false; page.reload(); } };
const finish = async () => { if (await end.send('POST', `care/${closing.value.id}/finish`)) { closing.value = null; page.reload(); } };
const people = computed(() => page.data.people.map((p) => ({ value: p.id, label: p.name })));
const groups = computed(() => [{ title: t('Open', 'Zinazoendelea'), rows: page.data.follow_ups.filter((f) => !f.done_on) }, { title: t('Finished', 'Zilizokamilika'), rows: page.data.follow_ups.filter((f) => f.done_on) }]);
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Member care', 'Ufuatiliaji wa wanachama') }}</h1><button v-if="can.care" class="btn btn-primary" @click="start()">{{ t('Add follow-up', 'Ongeza ufuatiliaji') }}</button></div>
        <div v-if="can.care" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Missed the last three sessions', 'Hawakuhudhuria vipindi vitatu vya mwisho') }}</h2><p class="small text-secondary">{{ t('Based on recorded attendance.', 'Kulingana na mahudhurio yaliyorekodiwa.') }}</p><div v-for="p in page.data.absent" :key="p.id" class="list-row"><div><b>{{ p.name }}</b> <a :href="'tel:' + p.phone" class="small">{{ p.phone }}</a></div><button class="btn btn-sm btn-primary" @click="start(p.id, 'absent')">{{ t('Follow up', 'Fuatilia') }}</button></div><p v-if="page.ready && !page.data.absent.length" class="text-secondary mb-0">{{ t('Nobody right now.', 'Hakuna mtu kwa sasa.') }}</p></div></div>
        <div v-for="g in groups" :key="g.title" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ g.title }}</h2><div v-for="f in g.rows" :key="f.id" class="list-row"><div><b>{{ f.name }}</b> <span class="badge b-plain">{{ CARE[f.reason]() }}</span> <a :href="'tel:' + f.phone" class="small">{{ f.phone }}</a><div class="small text-secondary">{{ date(f.date) }}<template v-if="f.assignee"> · {{ f.assignee }}</template></div><div class="small words">{{ f.note }}</div><div v-if="f.outcome" class="small words"><b>{{ t('Outcome:', 'Matokeo:') }}</b> {{ f.outcome }}</div></div><button v-if="!f.done_on && f.can_finish" class="btn btn-sm btn-primary" @click="end.reset(); closing = f">{{ t('Finish', 'Kamilisha') }}</button></div><p v-if="page.ready && !g.rows.length" class="text-secondary mb-0">{{ t('None.', 'Hakuna.') }}</p></div></div>
        <AppModal v-if="open" :title="t('Add follow-up', 'Ongeza ufuatiliaji')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="user_id" :form="form" :label="t('Member', 'Mwanachama')" :options="people" required /><FormField name="reason" :form="form" :label="t('Reason', 'Sababu')" :options="options(CARE)" /><FormField name="assigned_to" :form="form" :label="t('Who will follow up?', 'Nani atafuatilia?')" :empty="t('Not chosen', 'Hajachaguliwa')" :options="people" /><FormField name="note" type="textarea" :form="form" :label="t('Note', 'Maelezo')" :hint="t('Keep it short. Leave out private health or family details.', 'Andika kwa kifupi. Usiandike siri za afya au familia.')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <AppModal v-if="closing" :title="closing.name" @close="closing = null"><form class="d-grid gap-3" @submit.prevent="finish"><FormField name="outcome" type="textarea" :form="end" :label="t('What happened?', 'Matokeo yake?')" required /><p v-if="end.problem" class="text-danger mb-0">{{ end.problem }}</p><button class="btn btn-primary" :disabled="end.sending">{{ t('Finish', 'Kamilisha') }}</button></form></AppModal>
    </div>
</template>

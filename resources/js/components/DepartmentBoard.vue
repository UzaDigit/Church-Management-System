<script setup>
import { ref } from 'vue';
import { act, can, store, useForm, usePage } from '../store';
import { date, t, tr } from '../i18n';
/** Which departments have sent their part of the KDTC report. */
const props = defineProps({ period: Object, closed: Boolean });
const emit = defineEmits(['changed']);
const query = new URLSearchParams(props.period).toString();
const page = usePage(`department-reports?${query}`, { rows: [] });
const STATES = { sent: ['b-ok', () => t('Sent', 'Imetumwa')], draft: ['b-wait', () => t('Being written', 'Inaandikwa')], none: ['b-no', () => t('Not written', 'Haijaandikwa')] };
const back = ref(null); const form = useForm({ note: '' });
const giveBack = async () => { Object.assign(form.data, props.period, { department_id: back.value.id }); if (await form.send('POST', 'department-reports/back')) { back.value = null; page.reload(); emit('changed'); } };
</script>

<template>
    <div class="card"><div class="card-body"><div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3"><div><h2 class="h5 mb-1">{{ t('Department reports', 'Ripoti za idara') }}</h2><p class="text-secondary mb-0">{{ t('Each leader writes for their own department. What is sent comes into the report below by itself.', 'Kila kiongozi anaandika kuhusu idara yake. Iliyotumwa inaingia yenyewe kwenye ripoti iliyo hapa chini.') }}</p></div><button v-if="!closed" class="btn btn-sm btn-primary" :disabled="store.busy" @click="act('POST', 'department-reports/remind', period)">{{ t('Remind those who have not sent', 'Wakumbushe ambao hawajatuma') }}</button></div>
        <p v-if="page.problem" class="text-danger">{{ page.problem }}</p>
        <div v-for="r in page.data.rows" :key="r.id" class="list-row"><div><b>{{ tr(r) }}</b> <span class="badge" :class="STATES[r.state][0]">{{ STATES[r.state][1]() }}</span><div class="small text-secondary">{{ [r.leaders.length ? t('Leader: ', 'Kiongozi: ') + r.leaders.join(', ') : t('No leader with permission yet', 'Bado haina kiongozi mwenye ruhusa'), r.sent && date(r.sent)].filter(Boolean).join(' · ') }}</div></div>
            <div v-if="!closed" class="d-flex flex-wrap gap-2"><RouterLink v-if="can.admin" class="btn btn-sm btn-outline-primary" :to="{ name: 'department-report', query: { ...period, department: r.id } }">{{ r.state === 'none' ? t('Write', 'Andika') : t('Open', 'Fungua') }}</RouterLink><button v-if="r.state === 'sent'" class="btn btn-sm btn-outline-danger" @click="form.reset(); back = r">{{ t('Give back', 'Rudisha') }}</button></div></div></div>
        <AppModal v-if="back" :title="t('Give back: ', 'Rudisha: ') + tr(back)" @close="back = null"><form class="d-grid gap-3" @submit.prevent="giveBack"><FormField name="note" type="textarea" :form="form" :label="t('What should be corrected?', 'Nini kirekebishwe?')" maxlength="500" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Give back', 'Rudisha') }}</button></form></AppModal></div>
</template>

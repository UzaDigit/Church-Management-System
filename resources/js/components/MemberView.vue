<script setup>
import { computed, ref } from 'vue';
import { can, department, me, store, useForm } from '../store';
import { POSITIONS } from '../labels';
import PlaceFields from './PlaceFields.vue';
import { answer, blank, place, questions, tidy } from '../about';
import { date, moment, t, tr } from '../i18n';
import AboutFields from './AboutFields.vue';
/** Everything KDTC knows about one member, for those who manage members. */
const props = defineProps({ member: Object, details: Object });
const emit = defineEmits(['close', 'manage', 'saved', 'change']);
const wa = computed(() => `https://wa.me/${props.member.phone.replace(/\D/g, '')}`);
const m = computed(() => props.member);
const rows = computed(() => [[t('Phone', 'Simu'), m.value.phone + (m.value.phone_ok ? t(' (confirmed)', ' (imethibitishwa)') : '')], [t('Email', 'Barua pepe'), m.value.email], [t('Region', 'Mkoa'), m.value.region], [t('Church', 'Kanisa'), m.value.church], [t('Centre', 'Kituo'), store.state.centres.find((c) => c.id === m.value.centre_id)?.name], [t('Department', 'Idara'), m.value.department_id && `${tr(department(m.value.department_id))} (${POSITIONS[m.value.position]()})`], [t('Leadership', 'Uongozi'), tr(m.value, 'title') || t('Member', 'Mwanachama')], [t('Classes', 'Madarasa'), `${m.value.weeks_completed}/10`], [t('Registered', 'Alijisajili'), moment(m.value.registered_at)], [t('Joined (approved)', 'Alijiunga (alikubaliwa)'), m.value.status !== 'pending' && date(m.value.joined_on)], [t('Graduated', 'Alihitimu'), m.value.completed_on && date(m.value.completed_on)]].filter((r) => r[1]));
const about = computed(() => Object.entries(questions()).map(([k, q]) => [t(q.en, q.sw), answer(k, props.details)]).filter((r) => r[1]));
const editing = ref(false); const form = useForm({});
const edit = () => { form.reset({ ...blank(props.details), ...place(props.details), region: props.member.region }); editing.value = true; };
const save = async () => { tidy(form.data); if (await form.send('PUT', `members/${m.value.id}/details`)) { editing.value = false; emit('saved'); } };
</script>

<template>
    <AppModal :title="editing ? t('Edit details', 'Hariri taarifa') : t('Member details', 'Taarifa za mwanachama')" @close="$emit('close')">
        <form v-if="editing" class="d-grid gap-3" @submit.prevent="save"><PlaceFields :form="form" optional /><AboutFields :form="form" optional open /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><div class="d-flex gap-2"><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button><button type="button" class="btn btn-outline-primary" @click="editing = false">{{ t('Cancel', 'Ghairi') }}</button></div></form>
        <template v-else><div class="d-flex align-items-center gap-3 mb-3"><Avatar :src="m.photo" :name="m.name" :size="84" /><div><b class="fs-4 lh-sm d-block">{{ m.name }}</b><StatusBadge :status="m.status" /><div v-if="['suspended', 'inactive'].includes(m.status) && m.status_on" class="small">{{ date(m.status_on) }}{{ m.status_reason ? `. ${m.status_reason}` : '' }}</div></div></div>
            <div class="d-flex flex-wrap gap-2 mb-3"><a class="btn btn-sm btn-primary" :href="`tel:${m.phone}`">{{ t('Call', 'Piga simu') }}</a><a class="btn btn-sm btn-primary" :href="wa" target="_blank" rel="noopener">WhatsApp</a><button v-if="m.can_manage && m.status !== 'pending'" class="btn btn-sm btn-outline-primary" @click="$emit('manage')">{{ t('Manage', 'Simamia') }}</button><button v-if="m.can_manage" class="btn btn-sm btn-outline-primary" @click="edit">{{ t('Edit details', 'Hariri taarifa') }}</button></div>
            <div v-if="m.can_manage && m.id !== me.id && !['pending', 'declined'].includes(m.status)" class="d-flex flex-wrap gap-2 mb-3"><button v-if="m.status !== 'active'" class="btn btn-sm btn-primary" @click="$emit('change', 'active')">{{ t('Activate', 'Washa akaunti') }}</button><button v-if="m.status !== 'suspended'" class="btn btn-sm btn-outline-danger" @click="$emit('change', 'suspended')">{{ t('Suspend', 'Msimamishe') }}</button><button v-if="m.status !== 'inactive'" class="btn btn-sm btn-outline-danger" @click="$emit('change', 'inactive')">{{ t('Deactivate', 'Zima akaunti') }}</button><button v-if="can.admin" class="btn btn-sm btn-outline-danger" @click="$emit('change', 'delete')">{{ t('Delete', 'Mfute') }}</button></div>
            <h3 class="h5">{{ t('Membership', 'Uanachama') }}</h3><dl><template v-for="r in rows" :key="r[0]"><dt>{{ r[0] }}</dt><dd>{{ r[1] }}</dd></template></dl>
            <h3 class="h5 mt-4">{{ t('About them', 'Kuhusu yeye') }}</h3><dl v-if="about.length"><template v-for="r in about" :key="r[0]"><dt>{{ r[0] }}</dt><dd>{{ r[1] }}</dd></template></dl><p v-else class="mb-0">{{ t('Not filled in yet. The member sees a reminder on their first page.', 'Bado hajajaza. Anaona kumbusho kwenye ukurasa wake wa kwanza.') }}</p></template>
    </AppModal>
</template>

<style scoped>dl { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); margin: 0; } dt, dd { margin: 0; padding: .5rem 0; border-top: 1px solid var(--bs-border-color); } dt { font-weight: 500; color: var(--t-dim); padding-right: 1rem; } dd { font-weight: 700; overflow-wrap: anywhere; }</style>

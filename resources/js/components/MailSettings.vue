<script setup>
import { computed } from 'vue';
import { useForm } from '../store';
import { t } from '../i18n';
/** Connects the email sender KDTC chose. Used for notices, certificates, reports and password codes. */
const props = defineProps({ mail: Object });
const emit = defineEmits(['close', 'saved']);
const form = useForm({ way: props.mail.way ?? 'smtp', host: props.mail.host ?? '', port: props.mail.port ?? 587, user: props.mail.user ?? '', key: '', from: props.mail.from ?? '', name: props.mail.name ?? 'KDTC' });
const smtp = computed(() => form.data.way === 'smtp');
const kept = computed(() => props.mail.ready && form.data.way === props.mail.way && (!smtp.value || form.data.host === props.mail.host));
const save = async () => { form.data.host = form.data.host?.trim() || null; form.data.user = form.data.user?.trim() || null; if (await form.send('PUT', 'certificates/mail')) emit('saved'); };
</script>

<template>
    <AppModal :title="t('Email sender', 'Mtumaji wa barua pepe')" @close="$emit('close')"><form class="d-grid gap-3" autocomplete="off" @submit.prevent="save">
        <FormField name="way" :form="form" :label="t('Way of sending', 'Njia ya kutuma')" :options="[{ value: 'smtp', label: t('Any email account or company (SMTP)', 'Akaunti au kampuni yoyote ya barua pepe (SMTP)') }, { value: 'brevo', label: t('Brevo, with an API key', 'Brevo, kwa API key') }]" required />
        <template v-if="smtp"><p class="small text-secondary mb-0">{{ t('Your email company gives you these. For Gmail the server is smtp.gmail.com, and the password is an “app password” made in the Google account.', 'Kampuni yako ya barua pepe inakupa haya. Kwa Gmail, seva ni smtp.gmail.com, na nenosiri ni “app password” linalotengenezwa kwenye akaunti ya Google.') }}</p>
            <div class="row g-3"><div class="col-sm-8"><FormField name="host" :form="form" :label="t('Server', 'Seva')" placeholder="mail.kdtc.or.tz" required /></div><div class="col-sm-4"><FormField name="port" :form="form" :label="t('Port', 'Port')" :options="[587, 465, 2525, 25].map((v) => ({ value: v, label: String(v) }))" required /></div></div><p class="small text-secondary mb-0">{{ t('Some hosting companies block 587 and 465. If the test does not go, ask your email company for 2525, or use the other way of sending.', 'Baadhi ya kampuni za hosting huzuia 587 na 465. Jaribio lisipokwenda, uliza kampuni yako ya barua pepe kuhusu 2525, au tumia njia ile nyingine.') }}</p>
            <FormField name="user" :form="form" autocomplete="off" :label="t('Username', 'Jina la kuingilia')" :hint="t('Usually the whole email address.', 'Mara nyingi ni barua pepe nzima.')" /></template>
        <p v-else class="small text-secondary mb-0">{{ t('In your Brevo account, confirm the address KDTC sends from (Senders), then create an API key and paste it here.', 'Kwenye akaunti yako ya Brevo, thibitisha anwani ambayo KDTC inatumia kutuma (Senders), kisha tengeneza API key na uibandike hapa.') }}</p>
        <FormField name="key" type="password" autocomplete="new-password" :form="form" :label="smtp ? t('Password', 'Nenosiri') : 'API key'" :required="!kept" :hint="kept ? t('Already saved. Leave empty to keep it.', 'Imeshahifadhiwa. Acha wazi kuibakiza.') : t('It is stored locked and is never shown again.', 'Inahifadhiwa kwa kufungwa na haionyeshwi tena.')" /><FormField name="from" type="email" :form="form" :label="t('Send from', 'Barua pepe ya mtumaji')" required /><FormField name="name" :form="form" :label="t('Sender name', 'Jina la mtumaji')" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
</template>

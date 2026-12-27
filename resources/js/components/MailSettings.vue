<script setup>
import { useForm } from '../store';
import { t } from '../i18n';
/** Connects the email service (Brevo). Used for certificates and for email notifications. */
const props = defineProps({ mail: Object });
const emit = defineEmits(['close', 'saved']);
const form = useForm({ key: '', from: props.mail.from ?? '', name: props.mail.name ?? 'KDTC' });
const save = async () => { if (await form.send('PUT', 'certificates/mail')) emit('saved'); };
</script>

<template>
    <AppModal :title="t('Email service', 'Huduma ya barua pepe')" @close="$emit('close')"><form class="d-grid gap-3" autocomplete="off" @submit.prevent="save"><ol class="mb-0 ps-3"><li>{{ t('Open a free account at brevo.com.', 'Fungua akaunti ya bure brevo.com.') }}</li><li>{{ t('Add and confirm the address KDTC will send from (Senders).', 'Ongeza na thibitisha anwani ambayo KDTC itatumia kutuma (Senders).') }}</li><li>{{ t('Create an API key (SMTP & API, then API keys) and paste it here.', 'Tengeneza API key (SMTP & API, kisha API keys) na uibandike hapa.') }}</li></ol>
            <FormField name="key" type="password" autocomplete="new-password" :form="form" :label="t('API key', 'API key')" :hint="mail.ready ? t('Already saved. Leave empty to keep it.', 'Imeshahifadhiwa. Acha wazi kuibakiza.') : t('It is stored locked and is never shown again.', 'Inahifadhiwa kwa kufungwa na haionyeshwi tena.')" /><FormField name="from" type="email" :form="form" :label="t('Send from', 'Barua pepe ya mtumaji')" required /><FormField name="name" :form="form" :label="t('Sender name', 'Jina la mtumaji')" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
</template>

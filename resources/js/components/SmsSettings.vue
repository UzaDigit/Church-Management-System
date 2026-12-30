<script setup>
import { computed } from 'vue';
import { useForm } from '../store';
import { t } from '../i18n';
/** Connects the SMS company KDTC has an account with. Used for notices and for password codes. */
const props = defineProps({ sms: Object }); const emit = defineEmits(['close', 'saved']);
const form = useForm({ on: props.sms.ready || !props.sms.saved, way: props.sms.saved ? props.sms.way : 'beem', user: props.sms.user ?? '', key: '', from: props.sms.from ?? '' });
const WAYS = computed(() => ({
    beem: { site: 'beem.africa', user: 'API key', key: 'Secret key', about: t('In your Beem account open the API part and make a key. Copy the API key and the secret key here.', 'Kwenye akaunti yako ya Beem fungua sehemu ya API na utengeneze ufunguo. Nakili API key na secret key hapa.') },
    nextsms: { site: 'nextsms.co.tz', user: t('Username', 'Jina la kuingilia'), key: t('Password', 'Nenosiri'), about: t('Write the username and the password NextSMS gave you for sending through the API.', 'Andika jina la kuingilia na nenosiri ulilopewa na NextSMS kwa ajili ya API.') },
    africastalking: { site: 'africastalking.com', user: t('Username', 'Jina la akaunti'), key: 'API key', about: t('In your Africa’s Talking account open Settings and make an API key.', 'Kwenye akaunti yako ya Africa’s Talking fungua Settings na utengeneze API key.') },
}));
const way = computed(() => WAYS.value[form.data.way]); const kept = computed(() => props.sms.saved && form.data.way === props.sms.way);
const save = async () => { for (const k of ['user', 'from']) form.data[k] = form.data[k]?.trim() || null; if (await form.send('PUT', 'sms/connection')) emit('saved'); };
</script>

<template>
    <AppModal :title="t('SMS company', 'Kampuni ya SMS')" @close="$emit('close')"><form class="d-grid gap-3" autocomplete="off" @submit.prevent="save">
        <FormField name="on" type="checkbox" :form="form" :label="t('Use SMS', 'Tumia SMS')" />
        <FormField name="way" :form="form" :label="t('Company', 'Kampuni')" :options="[['beem', 'Beem'], ['nextsms', 'NextSMS'], ['africastalking', 'Africa’s Talking']].map(([value, label]) => ({ value, label }))" required /><p class="small text-secondary mb-0">{{ way.about }} ({{ way.site }})</p>
        <FormField name="user" :form="form" autocomplete="off" :label="way.user" :required="form.data.on" />
        <FormField name="key" type="password" autocomplete="new-password" :form="form" :label="way.key" :required="form.data.on && !kept" :hint="kept ? t('Already saved. Leave empty to keep it.', 'Imeshahifadhiwa. Acha wazi kuibakiza.') : t('It is stored locked and is never shown again.', 'Inahifadhiwa kwa kufungwa na haionyeshwi tena.')" />
        <FormField name="from" :form="form" maxlength="11" placeholder="KDTC" :label="t('Sender name', 'Jina la mtumaji')" :required="form.data.on && form.data.way !== 'africastalking'" :hint="t('The name people see on the SMS, 11 letters at most. Ask the company to register it first; it takes some days.', 'Jina ambalo watu wanaona kwenye SMS, herufi zisizozidi 11. Omba kampuni ilisajili kwanza; inachukua siku kadhaa.')" />
        <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
</template>

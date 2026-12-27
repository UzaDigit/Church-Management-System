<script setup>
import { useForm } from '../store';
import { t } from '../i18n';
/** Declining always asks why; the person reads the reason. */
const props = defineProps({ url: String, title: String });
const emit = defineEmits(['close', 'done']);
const form = useForm({ reason: '' });
const send = async () => { if (await form.send('POST', props.url)) { emit('done'); emit('close'); } };
</script>

<template><AppModal :title="title ?? t('Why is it declined?', 'Kwa nini imekataliwa?')" @close="emit('close')"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="reason" type="textarea" rows="3" maxlength="300" :form="form" :label="t('Reason', 'Sababu')" :hint="t('The person will read these words.', 'Mhusika atasoma maneno haya.')" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-outline-danger" :disabled="form.sending">{{ t('Decline', 'Kataa') }}</button></form></AppModal></template>

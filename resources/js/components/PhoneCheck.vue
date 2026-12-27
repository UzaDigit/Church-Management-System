<script setup>
import { ref } from 'vue';
import { me, useForm } from '../store';
import { t } from '../i18n';
/** Shows that the phone is really this person's, with a code by SMS. Only where KDTC has connected SMS. */
const sent = ref(false); const form = useForm({ code: '' });
const ask = async () => { if (await form.send('POST', 'phone/code')) { form.reset(); sent.value = true; } };
</script>

<template>
    <div v-if="me.can_check_phone && !me.phone_checked" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Confirm your phone', 'Thibitisha simu yako') }}</h2><p>{{ t(`We send a code by SMS to ${me.phone}.`, `Tunatuma namba kwa SMS kwenda ${me.phone}.`) }}</p>
        <form v-if="sent" class="d-grid gap-3" style="max-width: 320px" @submit.prevent="form.send('POST', 'phone/confirm')"><FormField name="code" :form="form" inputmode="numeric" autocomplete="one-time-code" maxlength="7" :label="t('The code', 'Namba uliyotumiwa')" required /><button class="btn btn-primary" :disabled="form.sending">{{ t('Confirm', 'Thibitisha') }}</button></form>
        <button class="btn" :class="sent ? 'btn-link px-0' : 'btn-primary'" :disabled="form.sending" @click="ask">{{ sent ? t('Send it again', 'Tuma tena') : t('Send me a code', 'Nitumie namba') }}</button><p v-if="form.problem" class="text-danger mb-0 mt-2">{{ form.problem }}</p></div></div>
</template>

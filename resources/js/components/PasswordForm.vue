<script setup>
import { useForm } from '../store';
import { t } from '../i18n';
const form = useForm({ current_password: '', password: '' });
const send = async () => { if (await form.send('PUT', 'password')) form.reset(); };
</script>

<template>
    <form class="d-grid gap-3 mt-3" @submit.prevent="send">
        <FormField name="current_password" :form="form" type="password" autocomplete="current-password" :label="t('Current or temporary password', 'Nenosiri la sasa au la muda')" required />
        <FormField name="password" :form="form" type="password" autocomplete="new-password" minlength="8" :label="t('New password', 'Nenosiri jipya')" :hint="t('8 characters or more', 'Herufi 8 au zaidi')" required />
        <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p>
        <div><button class="btn btn-primary" :disabled="form.sending">{{ t('Change password', 'Badili nenosiri') }}</button></div>
    </form>
</template>

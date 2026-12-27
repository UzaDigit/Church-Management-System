<script setup>
import { ref } from 'vue';
import AuthLayout from '../layouts/AuthLayout.vue';
import HelpLine from '../components/HelpLine.vue';
import { store, useForm } from '../store';
import { t } from '../i18n';
/** A new password with a code of six digits, sent to the person by SMS or email. */
const step = ref(1);
const form = useForm({ phone: '', code: '', password: '' });
const ask = async () => { if (await form.send('POST', 'password/forgot')) { form.data.code = ''; step.value = 2; } };
</script>

<template>
    <AuthLayout>
        <h1 class="mb-3">{{ t('Choose a new password', 'Weka nenosiri jipya') }}</h1>
        <div class="card"><div class="card-body d-grid gap-3">
            <p v-if="!store.state.can_reset" class="mb-0">{{ t('Ask the administrator for a temporary password.', 'Omba nenosiri la muda kwa msimamizi.') }}</p>
            <form v-else-if="step === 1" class="d-grid gap-3" @submit.prevent="ask"><p class="mb-0">{{ t('Write the phone number you registered with. We send you a code.', 'Andika namba ya simu uliyojisajili nayo. Tutakutumia namba ya siri.') }}</p><FormField name="phone" :form="form" type="tel" autocomplete="username" placeholder="07XX XXX XXX" :label="t('Phone number', 'Namba ya simu')" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Send me a code', 'Nitumie namba') }}</button></form>
            <form v-else class="d-grid gap-3" @submit.prevent="form.send('POST', 'password/reset')"><p class="mb-0">{{ t(`If ${form.data.phone} has an account, a code of six digits is on its way. Look in your messages and your email, also in spam.`, `Kama ${form.data.phone} ina akaunti, namba ya tarakimu sita inakuja. Angalia ujumbe wako na barua pepe, hata kwenye spam.`) }}</p>
                <FormField name="code" :form="form" inputmode="numeric" autocomplete="one-time-code" maxlength="7" :label="t('The code', 'Namba uliyotumiwa')" required /><FormField name="password" :form="form" type="password" autocomplete="new-password" minlength="8" :label="t('New password', 'Nenosiri jipya')" :hint="t('8 characters or more', 'Herufi 8 au zaidi')" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p>
                <button class="btn btn-primary" :disabled="form.sending">{{ t('Save and log in', 'Hifadhi na uingie') }}</button><button type="button" class="btn btn-outline-primary" @click="form.errors = {}; form.problem = ''; step = 1">{{ t('No code came', 'Sijapata namba') }}</button></form>
            <p v-if="step === 2" class="small text-secondary mb-0">{{ t('No email in your profile? Then ask KDTC for help here.', 'Hukuweka barua pepe kwenye wasifu wako? Omba msaada wa KDTC hapa.') }}</p>
            <HelpLine topic="password" :words="t('Shalom, I need help to log in to KDTC.', 'Shalom, naomba msaada wa kuingia kwenye mfumo wa KDTC.')" /><RouterLink to="/login">{{ t('Back to log in', 'Rudi kuingia') }}</RouterLink>
        </div></div>
    </AuthLayout>
</template>

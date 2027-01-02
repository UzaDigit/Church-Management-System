<script setup>
import AuthLayout from '../layouts/AuthLayout.vue';
import { act, store, useForm } from '../store';
import HelpLine from '../components/HelpLine.vue';
import { ROLES } from '../labels';
import { t } from '../i18n';
const form = useForm({ phone: '', password: '' });
</script>

<template>
    <AuthLayout>
        <h1 class="mb-3">{{ t('Log in', 'Ingia') }}</h1>
        <div class="card"><div class="card-body"><form class="d-grid gap-3" @submit.prevent="form.send('POST', 'login')">
            <FormField name="phone" :form="form" type="tel" autocomplete="username" placeholder="07XX XXX XXX" :label="t('Phone number', 'Namba ya simu')" required />
            <FormField name="password" :form="form" type="password" autocomplete="current-password" :label="t('Password', 'Nenosiri')" required />
            <p v-if="form.errors.password" class="mb-0">{{ t('Did you finish registering? If you did not press “Send my application” at step 3, you have no account yet.', 'Je, ulimaliza kujisajili? Kama hukubonyeza “Tuma maombi” kwenye hatua ya 3, bado huna akaunti.') }} <RouterLink to="/register">{{ t('Register', 'Jisajili') }}</RouterLink></p>
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p>
            <button class="btn btn-primary" :disabled="form.sending">{{ t('Log in', 'Ingia') }}</button>
            <p class="mb-0">{{ t('New here?', 'Mgeni hapa?') }} <RouterLink to="/register">{{ t('Become a member', 'Jiunge uwe mwanachama') }}</RouterLink>. <RouterLink v-if="store.state.can_reset" to="/forgot">{{ t('Forgot your password?', 'Umesahau nenosiri?') }}</RouterLink><template v-else>{{ t('Forgot your password? Ask the administrator for a temporary one.', 'Umesahau nenosiri? Omba la muda kwa msimamizi.') }}</template></p>
            <HelpLine topic="password" :words="t('Shalom, I need help to log in to KDTC.', 'Shalom, naomba msaada wa kuingia kwenye mfumo wa KDTC.')" />
        </form></div></div>
        <template v-if="store.state.demo"><h2 class="h5 mt-4">{{ t('Try the system as', 'Jaribu mfumo kama') }}</h2><div class="row g-2"><div v-for="(label, role) in ROLES" :key="role" class="col-6"><button class="btn btn-outline-primary w-100 py-3" @click="act('POST', 'demo', { role })">{{ label() }}</button></div></div></template>
    </AuthLayout>
</template>

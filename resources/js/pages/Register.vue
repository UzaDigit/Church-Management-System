<script setup>
import AuthLayout from '../layouts/AuthLayout.vue';
import { store, useForm } from '../store';
import { REGIONS } from '../labels';
import { t, tr } from '../i18n';
import { useRoute } from 'vue-router';
const wanted = Number(useRoute().query.class) || null;
const form = useForm({ wants_class_id: wanted, name: '', phone: '', email: '', region: 'Dar es Salaam', church: '', department_id: null, centre_id: null, password: '', agree: false });
</script>

<template>
    <AuthLayout>
        <h1 class="mb-3">{{ t('Become a member', 'Jiunge na KDTC') }}</h1><p v-if="wanted">{{ t('Register first. Once you are approved, you will be in the class you chose.', 'Jisajili kwanza. Ukishaidhinishwa, utakuwa kwenye darasa ulilochagua.') }}</p>
        <div class="card"><div class="card-body"><form class="d-grid gap-3" @submit.prevent="form.send('POST', 'register')">
            <FormField name="name" :form="form" autocomplete="name" :label="t('Full name', 'Jina kamili')" required />
            <div class="row g-3">
                <div class="col-sm-6"><FormField name="phone" :form="form" type="tel" autocomplete="tel" placeholder="07XX XXX XXX" :label="t('Phone number', 'Namba ya simu')" required /></div>
                <div class="col-sm-6"><FormField name="email" :form="form" type="email" autocomplete="email" :label="t('Email (optional)', 'Barua pepe (si lazima)')" /></div>
                <div class="col-sm-6"><FormField name="region" :form="form" :label="t('Region', 'Mkoa')" :options="REGIONS.map((r) => ({ value: r, label: r }))" /></div>
                <div class="col-sm-6"><FormField name="church" :form="form" :label="t('Your church', 'Kanisa lako')" required /></div>
            </div>
            <FormField name="department_id" :form="form" :label="t('Department you want to serve in', 'Idara unayotaka kuhudumu')" :empty="t('Not yet', 'Bado')" :options="store.state.public.departments.map((d) => ({ value: d.id, label: tr(d) }))" />
            <FormField v-if="store.state.public.centres.length" name="centre_id" :form="form" :label="t('Centre', 'Kituo')" :empty="t('Main centre', 'Kituo kikuu')" :options="store.state.public.centres.map((c) => ({ value: c.id, label: [c.name, c.region].filter(Boolean).join(', ') }))" />
            <FormField name="password" :form="form" type="password" autocomplete="new-password" minlength="8" :label="t('Password', 'Nenosiri')" :hint="t('8 characters or more', 'Herufi 8 au zaidi')" required />
            <div class="form-check"><input id="f-agree" v-model="form.data.agree" type="checkbox" class="form-check-input" :class="{ 'is-invalid': form.errors.agree }" required><label for="f-agree" class="form-check-label">{{ t('I accept the', 'Nakubali') }} <a href="/terms" target="_blank">{{ t('terms and conditions', 'vigezo na masharti') }}</a> {{ t('and the', 'na') }} <a href="/privacy" target="_blank">{{ t('privacy policy', 'sera ya faragha') }}</a>. {{ t('I consent to KDTC using my details, including those that show my faith, and keeping them with service providers outside Tanzania.', 'Naridhia KDTC itumie taarifa zangu, zikiwemo zinazoonyesha imani yangu, na izihifadhi kwa watoa huduma walio nje ya Tanzania.') }}</label><div v-if="form.errors.agree" class="invalid-feedback d-block">{{ form.errors.agree }}</div></div>
            <p v-if="form.problem || form.errors.wants_class_id" class="text-danger mb-0">{{ form.problem || form.errors.wants_class_id }}</p>
            <button class="btn btn-primary" :disabled="form.sending">{{ t('Register', 'Jisajili') }}</button>
            <p class="mb-0">{{ t('Already a member?', 'Tayari ni mwanachama?') }} <RouterLink to="/login">{{ t('Log in', 'Ingia') }}</RouterLink></p>
        </form></div></div>
    </AuthLayout>
</template>

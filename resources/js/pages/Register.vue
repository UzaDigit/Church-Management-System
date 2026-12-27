<script setup>
import AuthLayout from '../layouts/AuthLayout.vue';
import { store, useForm } from '../store';
import { REGIONS } from '../labels';
import { t, tr } from '../i18n';
import { useRoute } from 'vue-router';
import { nextTick, ref } from 'vue';
import { blank, tidy } from '../about';
import AboutFields from '../components/AboutFields.vue';
const wanted = Number(useRoute().query.class) || null;
const form = useForm({ wants_class_id: wanted, name: '', phone: '', email: '', region: 'Dar es Salaam', church: '', department_id: null, centre_id: null, password: '', agree: false, ...blank() });
const step = ref(1); const one = ref(null);
const next = () => { for (const x of one.value.querySelectorAll('input, select')) if (!x.reportValidity()) return; step.value = 2; scrollTo(0, 0); };
const send = async () => { if (step.value === 1) return next(); tidy(form.data); if (!await form.send('POST', 'register') && ['name', 'phone', 'email', 'region', 'church', 'password'].some((k) => form.errors[k])) step.value = 1; await nextTick(); document.querySelector('.is-invalid')?.scrollIntoView({ block: 'center' }); };
</script>

<template>
    <AuthLayout>
        <h1 class="mb-3">{{ t('Become a member', 'Jiunge na KDTC') }}</h1><p v-if="wanted">{{ t('Register first. Once you are approved, you will be in the class you chose.', 'Jisajili kwanza. Ukishaidhinishwa, utakuwa kwenye darasa ulilochagua.') }}</p>
        <div class="card"><div class="card-body"><form class="d-grid gap-3" @submit.prevent="send"><p class="mb-0 text-secondary">{{ step === 1 ? t('Step 1 of 2: your account', 'Hatua ya 1 kati ya 2: akaunti yako') : t('Step 2 of 2: about you', 'Hatua ya 2 kati ya 2: kukuhusu') }}</p><div v-show="step === 1" ref="one"><div class="d-grid gap-3">
            <FormField name="name" :form="form" autocomplete="name" :label="t('Full name', 'Jina kamili')" required />
            <div class="row g-3">
                <div class="col-sm-6"><FormField name="phone" :form="form" type="tel" autocomplete="tel" placeholder="07XX XXX XXX" :label="t('Phone number', 'Namba ya simu')" required /></div>
                <div class="col-sm-6"><FormField name="email" :form="form" type="email" autocomplete="email" :label="t('Email (optional)', 'Barua pepe (si lazima)')" /></div>
                <div class="col-sm-6"><FormField name="region" :form="form" :label="t('Region', 'Mkoa')" :options="REGIONS.map((r) => ({ value: r, label: r }))" /></div>
                <div class="col-sm-6"><FormField name="church" :form="form" :label="t('Your church', 'Kanisa lako')" required /></div>
            </div>
            <FormField name="password" :form="form" type="password" autocomplete="new-password" minlength="8" :label="t('Password', 'Nenosiri')" :hint="t('8 characters or more', 'Herufi 8 au zaidi')" required />
            <button type="button" class="btn btn-primary" @click="next">{{ t('Continue', 'Endelea') }}</button></div></div>
            <div v-if="step === 2" class="d-grid gap-3"><p class="mb-0">{{ t('This helps KDTC prepare teaching and help that suit you.', 'Hii inaisaidia KDTC kuandaa mafundisho na msaada unaokufaa.') }}</p><AboutFields :form="form" />
            <FormField name="department_id" :form="form" :label="t('Department you want to serve in', 'Idara unayotaka kuhudumu')" :empty="t('Not yet', 'Bado')" :options="store.state.public.departments.map((d) => ({ value: d.id, label: tr(d) }))" />
            <FormField v-if="store.state.public.centres.length" name="centre_id" :form="form" :label="t('Centre', 'Kituo')" :empty="t('Main centre', 'Kituo kikuu')" :options="store.state.public.centres.map((c) => ({ value: c.id, label: [c.name, c.region].filter(Boolean).join(', ') }))" />
            <div class="form-check"><input id="f-agree" v-model="form.data.agree" type="checkbox" class="form-check-input" :class="{ 'is-invalid': form.errors.agree }" required><label for="f-agree" class="form-check-label">{{ t('I accept the', 'Nakubali') }} <a href="/terms" target="_blank">{{ t('terms and conditions', 'vigezo na masharti') }}</a> {{ t('and the', 'na') }} <a href="/privacy" target="_blank">{{ t('privacy policy', 'sera ya faragha') }}</a>. {{ t('I consent to KDTC using my details, including those that show my faith, and keeping them with service providers outside Tanzania.', 'Naridhia KDTC itumie taarifa zangu, zikiwemo zinazoonyesha imani yangu, na izihifadhi kwa watoa huduma walio nje ya Tanzania.') }}</label><div v-if="form.errors.agree" class="invalid-feedback d-block">{{ form.errors.agree }}</div></div>
            <p v-if="form.problem || form.errors.wants_class_id" class="text-danger mb-0">{{ form.problem || form.errors.wants_class_id }}</p>
            <div class="d-flex gap-2"><button type="button" class="btn btn-outline-primary" @click="step = 1">{{ t('Back', 'Rudi') }}</button><button class="btn btn-primary flex-grow-1" :disabled="form.sending">{{ t('Register', 'Jisajili') }}</button></div></div>
            <p class="mb-0">{{ t('Already a member?', 'Tayari ni mwanachama?') }} <RouterLink to="/login">{{ t('Log in', 'Ingia') }}</RouterLink></p>
        </form></div></div>
    </AuthLayout>
</template>

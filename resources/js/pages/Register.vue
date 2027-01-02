<script setup>
import AuthLayout from '../layouts/AuthLayout.vue';
import { store, useForm } from '../store';
import { t, tr } from '../i18n';
import { HQ } from '../labels';
import { useRoute } from 'vue-router';
import { nextTick, ref, watch } from 'vue';
import { blank, place, tidy } from '../about';
import PlaceFields from '../components/PlaceFields.vue';
import AboutFields from '../components/AboutFields.vue';
import SalvationQuestion from '../components/SalvationQuestion.vue';
const query = useRoute().query; const wanted = Number(query.class) || null; const programme = Number(query.programme) || null;
const form = useForm({ wants_class_id: wanted, wants_activity_id: programme, name: '', phone: '', email: '', region: null, ...place(), church: '', department_id: null, centre_id: null, password: '', agree: false, ...blank(), saved: null, saved_when: null, saved_ready: null });
// Sent already at the end of the short journey of salvation.
try { Object.assign(form.data, JSON.parse(sessionStorage.getItem('kdtc-join') ?? '{}')); } catch { /* nothing kept */ }
// What is filled in stays in this tab until it is sent, so a reload or the back button loses nothing. Never the password.
watch(form.data, (d) => { try { sessionStorage.setItem('kdtc-join', JSON.stringify({ ...d, password: undefined, agree: undefined, wants_class_id: undefined, wants_activity_id: undefined })); } catch { /* fine */ } }, { deep: true });
const step = ref(1); const one = ref(null);
const two = ref(null);
const ok = (box) => [...box.querySelectorAll('input, select')].every((x) => x.reportValidity());
const next = () => { if (ok(step.value === 1 ? one.value : two.value)) { step.value += 1; scrollTo(0, 0); } };
const back = () => { step.value -= 1; scrollTo(0, 0); };
const send = async () => {
    if (step.value < 3) return next();
    tidy(form.data);
    if (await form.send('POST', 'register')) { try { sessionStorage.removeItem('kdtc-join'); } catch { /* fine */ } return; }
    const wrong = Object.keys(form.errors);   // go to the step that has the problem
    if (wrong.some((k) => ['name', 'phone', 'email', 'region', 'district', 'ward', 'street', 'church', 'password'].includes(k))) step.value = 1; else if (wrong.some((k) => !k.startsWith('saved') && k !== 'agree')) step.value = 2;
    await nextTick(); document.querySelector('.is-invalid')?.scrollIntoView({ block: 'center' });
};
const STEPS = [() => t('your account', 'akaunti yako'), () => t('about you', 'kukuhusu'), () => t('your salvation', 'wokovu wako')];
</script>

<template>
    <AuthLayout>
        <h1 class="mb-3">{{ t('Become a member', 'Jiunge na KDTC') }}</h1><p v-if="wanted">{{ t('Register first. Once you are approved, you will be in the class you chose.', 'Jisajili kwanza. Ukishaidhinishwa, utakuwa kwenye darasa ulilochagua.') }}</p><p v-if="programme">{{ t('Register as a member first. Once you are approved, your name is put on the programme you chose.', 'Jisajili kwanza kuwa mwanachama. Ukishaidhinishwa, jina lako litaingia kwenye programu uliyochagua.') }}</p>
        <div class="card"><div class="card-body"><form class="d-grid gap-3" @submit.prevent="send"><div><p class="mb-2 fs-5 fw-bold">{{ t(`Step ${step} of 3: `, `Hatua ya ${step} kati ya 3: `) + STEPS[step - 1]() }}</p><div class="steps" aria-hidden="true"><i v-for="n in 3" :key="n" :class="{ on: n <= step }"></i></div><p class="mb-0 mt-2">{{ t('You are not registered until you reach step 3 and press “Send my application”.', 'Hujajisajili mpaka ufike hatua ya 3 na kubonyeza “Tuma maombi”.') }}</p><p class="small mb-0 mt-2">{{ t('Fields with a', 'Sehemu zenye') }} <span class="star">*</span> {{ t('must be filled.', 'ni lazima kujaza.') }}</p></div><div v-show="step === 1" ref="one"><div class="d-grid gap-3">
            <FormField name="name" :form="form" autocomplete="name" :label="t('Full name', 'Jina kamili')" required />
            <div class="row g-3">
                <div class="col-sm-6"><FormField name="phone" :form="form" type="tel" autocomplete="tel" placeholder="07XX XXX XXX" :label="t('Phone number', 'Namba ya simu')" required /></div>
                <div class="col-sm-6"><FormField name="email" :form="form" type="email" autocomplete="email" :label="t('Email (optional)', 'Barua pepe (si lazima)')" /></div>
                <div class="col-sm-6"><FormField name="church" :form="form" :label="t('Your church', 'Kanisa lako')" required /></div>
            </div>
            <div><h2 class="h5">{{ t('Where you live', 'Unapoishi') }}</h2><PlaceFields :form="form" /></div>
            <FormField name="password" :form="form" type="password" autocomplete="new-password" minlength="8" :label="t('Password', 'Nenosiri')" :hint="t('8 characters or more', 'Herufi 8 au zaidi')" required />
            <button type="button" class="btn btn-primary" @click="next">{{ t('Continue', 'Endelea') }}</button></div></div>
            <div v-show="step === 2" ref="two"><div v-if="step > 1" class="d-grid gap-3"><p class="mb-0">{{ t('This helps KDTC prepare teaching and help that suit you.', 'Hii inaisaidia KDTC kuandaa mafundisho na msaada unaokufaa.') }}</p><AboutFields :form="form" />
            <FormField name="department_id" :form="form" :label="t('Department you want to serve in', 'Idara unayotaka kuhudumu')" :empty="t('Not yet', 'Bado')" :options="store.state.public.departments.map((d) => ({ value: d.id, label: tr(d) }))" />
            <FormField v-if="store.state.public.centres.length" name="centre_id" :form="form" :label="t('Centre', 'Kituo')" :empty="HQ" :options="store.state.public.centres.map((c) => ({ value: c.id, label: [c.name, c.region].filter(Boolean).join(', ') }))" />
            <div class="d-flex gap-2"><button type="button" class="btn btn-outline-primary" @click="back">{{ t('Back', 'Rudi') }}</button><button type="button" class="btn btn-primary flex-grow-1" @click="next">{{ t('Continue', 'Endelea') }}</button></div></div></div>
            <div v-if="step === 3" class="d-grid gap-3"><SalvationQuestion :form="form" />
            <div class="form-check"><input id="f-agree" v-model="form.data.agree" type="checkbox" class="form-check-input" :class="{ 'is-invalid': form.errors.agree }" required><label for="f-agree" class="form-check-label">{{ t('I accept the', 'Nakubali') }} <a href="/terms" target="_blank">{{ t('terms and conditions', 'vigezo na masharti') }}</a> {{ t('and the', 'na') }} <a href="/privacy" target="_blank">{{ t('privacy policy', 'sera ya faragha') }}</a>. {{ t('I consent to KDTC using my details, including those that show my faith, and keeping them with service providers outside Tanzania.', 'Naridhia KDTC itumie taarifa zangu, zikiwemo zinazoonyesha imani yangu, na izihifadhi kwa watoa huduma walio nje ya Tanzania.') }}</label><div v-if="form.errors.agree" class="invalid-feedback d-block">{{ form.errors.agree }}</div></div>
            <p v-if="form.problem || form.errors.wants_class_id || form.errors.wants_activity_id" class="text-danger mb-0">{{ form.problem || form.errors.wants_class_id || form.errors.wants_activity_id }}</p>
            <div class="d-flex gap-2"><button type="button" class="btn btn-outline-primary" @click="back">{{ t('Back', 'Rudi') }}</button><button class="btn btn-primary flex-grow-1" :disabled="form.sending">{{ t('Send my application', 'Tuma maombi') }}</button></div></div>
            <p class="mb-0">{{ t('Already a member?', 'Tayari ni mwanachama?') }} <RouterLink to="/login">{{ t('Log in', 'Ingia') }}</RouterLink></p>
        </form></div></div>
    </AuthLayout>
</template>

<style scoped>.steps { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; } .steps i { height: 8px; border-radius: 4px; background: var(--c-soft); } .steps .on { background: var(--k-gold); color: var(--k-ink); }</style>

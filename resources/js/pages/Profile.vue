<script setup>
import MyLogins from '../components/MyLogins.vue';
import { ref } from 'vue';
import { department, me, useForm } from '../store';
import { place } from '../about';
import PlaceFields from '../components/PlaceFields.vue';
import { date, t, tr } from '../i18n';
import SalvationCard from '../components/SalvationCard.vue';
import AboutCard from '../components/AboutCard.vue';
import MyPublicProfile from '../components/MyPublicProfile.vue';
import PhotoPicker from '../components/PhotoPicker.vue';
import PhoneCheck from '../components/PhoneCheck.vue';
import PasswordForm from '../components/PasswordForm.vue';
const form = useForm({ name: me.value.name, phone: me.value.phone, email: me.value.email, region: me.value.region, church: me.value.church, wants_email: me.value.wants_email, wants_sms: me.value.wants_sms, ...place(me.value.about) });
const leaving = ref(false);
const leave = useForm({ current_password: '' });
</script>

<template>
    <div class="d-grid gap-4" style="max-width: 720px">
        <h1>{{ t('My profile', 'Wasifu wangu') }}</h1>
        <div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Photo', 'Picha') }}</h2><PhotoPicker /><p class="small text-secondary mb-0 mt-2">{{ t('Leaders can see your photo. It appears with a testimony only if you allow it there.', 'Viongozi wanaweza kuona picha yako. Itaonekana kwenye ushuhuda tu ukiruhusu.') }}</p></div></div>
        <MyPublicProfile v-if="me.role !== 'member'" />
        <div class="card"><div class="card-body"><form class="d-grid gap-3" @submit.prevent="form.send('PUT', 'profile')"><FormField name="name" :form="form" :label="t('Full name', 'Jina kamili')" required />
            <div class="row g-3"><div class="col-sm-6"><FormField name="phone" type="tel" :form="form" :label="t('Phone (used to log in)', 'Simu (ya kuingilia)')" required /></div><div class="col-sm-6"><FormField name="email" type="email" :form="form" :label="t('Email', 'Barua pepe')" :hint="t('Receipts, notices and your certificate are sent here.', 'Risiti, taarifa na cheti chako vitatumwa hapa.')" /></div><div class="col-sm-6"><FormField name="church" :form="form" :label="t('Your church', 'Kanisa lako')" /></div></div>
            <div><h3 class="h5">{{ t('Where you live', 'Unapoishi') }}</h3><PlaceFields :form="form" /></div>
            <FormField name="wants_email" type="checkbox" :form="form" :label="t('Send me notices by email', 'Nitumie taarifa kwa barua pepe')" /><FormField name="wants_sms" type="checkbox" :form="form" :label="t('Send me notices by SMS', 'Nitumie taarifa kwa SMS')" />
            <p class="text-secondary mb-0">{{ t('Department', 'Idara') }}: <b>{{ me.department_id ? tr(department(me.department_id)) : '–' }}</b> · {{ t('Joined', 'Ulijiunga') }} {{ date(me.joined_on) }}</p><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><div><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></div></form></div></div>
        <PhoneCheck />
        <AboutCard />
        <SalvationCard v-if="me.about && me.about.saved !== 'yes'" />
        <div class="card"><div class="card-body"><h2 class="card-title">{{ t('Password', 'Nenosiri') }}</h2><PasswordForm /></div></div>
        <MyLogins />
        <div v-if="me.role !== 'admin'"><button class="btn btn-outline-danger" @click="leaving = true">{{ t('Delete my account', 'Futa akaunti yangu') }}</button></div>
        <AppModal v-if="leaving" :title="t('Delete my account', 'Futa akaunti yangu')" @close="leaving = false"><form class="d-grid gap-3" @submit.prevent="leave.send('DELETE', 'account')"><p class="mb-0">{{ t('Your details, testimonies and prayer requests are removed for good. Contribution amounts stay in KDTC accounts without your name.', 'Taarifa zako, shuhuda na maombi vitafutwa kabisa. Kiasi cha michango kitabaki kwenye hesabu za KDTC bila jina lako.') }}</p><FormField name="current_password" type="password" :form="leave" :label="t('Password', 'Nenosiri')" required /><p v-if="leave.problem" class="text-danger mb-0">{{ leave.problem }}</p><button class="btn btn-outline-danger" :disabled="leave.sending">{{ t('Delete for good', 'Futa kabisa') }}</button></form></AppModal>
    </div>
</template>

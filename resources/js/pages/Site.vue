<script setup>
import { reactive, ref, watch } from 'vue';
import { ask, useForm, usePage } from '../store';
import { date, t } from '../i18n';
import LegalText from '../components/LegalText.vue';
import NumberSettings from '../components/NumberSettings.vue';
/** What visitors read: contacts at the foot, the two policies, and the numbers. */
const page = usePage('settings/site', { contact: {}, legal: {} });
const contact = useForm({}); const legal = reactive({ terms: useForm({ sw: '', en: '' }), privacy: useForm({ sw: '', en: '' }) });
const open = ref(null); const seeing = ref(false); const lang = ref('sw');
const NAMES = { terms: () => t('Terms and conditions', 'Vigezo na masharti'), privacy: () => t('Privacy policy', 'Sera ya faragha') };
const fresh = () => { contact.reset({ ...page.data.contact }); for (const n of ['terms', 'privacy']) legal[n].reset({ sw: page.data.legal[n].sw, en: page.data.legal[n].en }); };
watch(() => page.ready, (ready) => ready && fresh(), { immediate: true });
const saveContact = async () => { for (const k in contact.data) if (contact.data[k] === '') contact.data[k] = null; if (await contact.send('PUT', 'settings/contact')) { await page.reload(); fresh(); } };
const saveLegal = async (n) => { if (await legal[n].send('PUT', `settings/legal/${n}`)) { await page.reload(); fresh(); } };
const restore = async (n) => { if (await ask(t('Bring back the text that came with the system? Your own text is deleted.', 'Urudishe maandishi yaliyokuja na mfumo? Maandishi yako yatafutwa.'))) { legal[n].data = { sw: null, en: null }; await saveLegal(n); } };
</script>

<template>
    <div class="d-grid gap-4"><h1>{{ t('Website and policies', 'Tovuti na sera') }}</h1><p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p><template v-if="page.ready">
        <form class="card" @submit.prevent="saveContact"><div class="card-body"><h2 class="card-title">{{ t('Location and contacts', 'Mahali na mawasiliano') }}</h2><p class="small text-secondary">{{ t('Shown at the foot of the public page. What you leave empty is not shown.', 'Vinaonekana chini ya ukurasa wa umma. Utakachoacha wazi hakitaonekana.') }}</p><div class="row g-3">
            <div class="col-12"><FormField name="address" type="textarea" rows="2" :form="contact" :label="t('Where KDTC is', 'KDTC ilipo')" :placeholder="t('Building, street, ward, district, region', 'Jengo, mtaa, kata, wilaya, mkoa')" maxlength="300" /></div><div class="col-md-6"><FormField name="map" type="url" :form="contact" :label="t('Google Maps link', 'Link ya Google Maps')" placeholder="https://maps.app.goo.gl/…" /></div><div class="col-md-6"><FormField name="hours" :form="contact" :label="t('Office hours', 'Saa za ofisi')" maxlength="160" /></div>
            <div class="col-md-4"><FormField name="phone" type="tel" :form="contact" :label="t('Phone', 'Simu')" placeholder="07XX XXX XXX" /></div><div class="col-md-4"><FormField name="whatsapp" type="tel" :form="contact" label="WhatsApp" placeholder="07XX XXX XXX" /></div><div class="col-md-4"><FormField name="email" type="email" :form="contact" :label="t('Email', 'Barua pepe')" /></div>
            <div class="col-md-6"><FormField name="support_name" :form="contact" :label="t('Who helps with registering', 'Anayesaidia kujisajili')" maxlength="120" /></div><div class="col-md-6"><FormField name="support_phone" type="tel" :form="contact" :label="t('Their WhatsApp number', 'Namba yake ya WhatsApp')" :hint="t('Empty: the KDTC number is used.', 'Ukiacha wazi: itatumika namba ya KDTC.')" /></div>
            <div class="col-md-4"><FormField name="facebook" type="url" :form="contact" label="Facebook" placeholder="https://" /></div><div class="col-md-4"><FormField name="instagram" type="url" :form="contact" label="Instagram" placeholder="https://" /></div><div class="col-md-4"><FormField name="youtube" type="url" :form="contact" label="YouTube" placeholder="https://" /></div></div>
            <p v-if="contact.problem" class="text-danger mb-0 mt-2">{{ contact.problem }}</p><button class="btn btn-primary mt-3" :disabled="contact.sending">{{ t('Save the contacts', 'Hifadhi mawasiliano') }}</button></div></form>

        <div v-for="n in ['terms', 'privacy']" :key="n" class="card"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="card-title mb-1">{{ NAMES[n]() }}</h2><div class="small text-secondary">{{ (page.data.legal[n].own ? t('Your own text, ', 'Maandishi yako, ') : t('Draft that came with the system, ', 'Rasimu iliyokuja na mfumo, ')) + date(page.data.legal[n].on) }}</div></div><div class="d-flex gap-2"><a class="btn btn-sm btn-outline-primary" :href="`/${n}`" target="_blank">{{ t('Open the page', 'Fungua ukurasa') }}</a><button class="btn btn-sm btn-primary" @click="open = open === n ? null : n">{{ open === n ? t('Hide', 'Ficha') : t('Change', 'Badili') }}</button></div></div>
            <form v-if="open === n" class="d-grid gap-3 mt-3" @submit.prevent="saveLegal(n)"><p class="small mb-0">{{ t('Paste or edit the text in both languages. Begin a heading with "## " and a list item with "- ".', 'Bandika au hariri maandishi kwa lugha zote mbili. Anza kichwa cha habari kwa "## " na kipengele cha orodha kwa "- ".') }}</p><div class="d-flex flex-wrap gap-2"><button v-for="[k, l] in [['sw', 'Kiswahili'], ['en', 'English']]" :key="k" type="button" class="btn btn-sm" :class="lang === k ? 'btn-dark' : 'btn-outline-primary'" @click="lang = k">{{ l }}</button><button type="button" class="btn btn-sm btn-outline-primary" @click="seeing = !seeing">{{ seeing ? t('Edit', 'Hariri') : t('Preview', 'Ona litakavyoonekana') }}</button></div>
                <LegalText v-if="seeing" :text="legal[n].data[lang]" /><FormField v-else :key="lang" :name="lang" type="textarea" rows="16" :form="legal[n]" :label="lang === 'sw' ? 'Kiswahili' : 'English'" maxlength="40000" required /><p v-if="legal[n].problem || legal[n].errors.sw || legal[n].errors.en" class="text-danger mb-0">{{ legal[n].problem || legal[n].errors.sw || legal[n].errors.en }}</p>
                <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="legal[n].sending">{{ t('Save', 'Hifadhi') }}</button><button v-if="page.data.legal[n].own" type="button" class="btn btn-outline-danger" @click="restore(n)">{{ t('Bring back the draft', 'Rudisha rasimu') }}</button></div></form></div></div>
        <NumberSettings /></template></div>
</template>

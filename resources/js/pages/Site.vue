<script setup>
import { reactive, ref, watch } from 'vue';
import { ask, useForm, usePage } from '../store';
import { TOPICS } from '../labels';
import { date, t } from '../i18n';
import LegalText from '../components/LegalText.vue';
import AboutSettings from '../components/AboutSettings.vue';
import FrontSettings from '../components/FrontSettings.vue';
import InfoSettings from '../components/InfoSettings.vue';
import LeaderSettings from '../components/LeaderSettings.vue';
import OfficeHours from '../components/OfficeHours.vue';
import ProgrammeSettings from '../components/ProgrammeSettings.vue';
import NumberSettings from '../components/NumberSettings.vue';
/** What visitors read: contacts at the foot, the two policies, and the numbers. */
const page = usePage('settings/site', { contact: {}, legal: {} });
const contact = useForm({ lines: [] });
const addLine = () => { const used = contact.data.lines.map((l) => l.topic); contact.data.lines.push({ topic: Object.keys(TOPICS).find((k) => !used.includes(k)) ?? 'other', label: null, name: null, phone: '', call: true, whatsapp: true }); }; const legal = reactive({ terms: useForm({ sw: '', en: '' }), privacy: useForm({ sw: '', en: '' }), salvation: useForm({ sw: '', en: '' }), prayer: useForm({ sw: '', en: '' }) });
const open = ref(null); const seeing = ref(false); const lang = ref('sw');
const NAMES = { terms: () => t('Terms and conditions', 'Vigezo na masharti'), privacy: () => t('Privacy policy', 'Sera ya faragha'), salvation: () => t('The meaning of salvation (last step of registering)', 'Maana ya kuokoka (hatua ya mwisho ya kujisajili)'), prayer: () => t('The prayer of salvation', 'Sala ya wokovu') };
const fresh = () => { contact.reset({ ...page.data.contact, lines: page.data.contact.lines.map((l) => ({ ...l })) }); for (const n of Object.keys(legal)) legal[n].reset({ sw: page.data.legal[n].sw, en: page.data.legal[n].en }); };
watch(() => page.ready, (ready) => ready && fresh(), { immediate: true });
const saveContact = async () => { for (const k in contact.data) if (contact.data[k] === '') contact.data[k] = null; if (await contact.send('PUT', 'settings/contact')) { await page.reload(); fresh(); } };
const saveLegal = async (n) => { if (await legal[n].send('PUT', `settings/legal/${n}`)) { await page.reload(); fresh(); } };
const restore = async (n) => { if (await ask(t('Bring back the text that came with the system? Your own text is deleted.', 'Urudishe maandishi yaliyokuja na mfumo? Maandishi yako yatafutwa.'))) { legal[n].data = { sw: null, en: null }; await saveLegal(n); } };
</script>

<template>
    <div class="d-grid gap-4"><h1>{{ t('Website and policies', 'Tovuti na sera') }}</h1><p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p><template v-if="page.ready">
        <form class="card" @submit.prevent="saveContact"><div class="card-body"><h2 class="card-title">{{ t('Location and contacts', 'Mahali na mawasiliano') }}</h2><p class="small text-secondary">{{ t('Shown at the foot of the public page. What you leave empty is not shown.', 'Vinaonekana chini ya ukurasa wa umma. Utakachoacha wazi hakitaonekana.') }}</p><div class="row g-3">
            <div class="col-md-6"><FormField name="address_en" type="textarea" rows="2" :form="contact" :label="t('Where KDTC is, in English', 'KDTC ilipo, kwa Kiingereza')" :hint="t('Empty: the Swahili words are used.', 'Ukiacha wazi: yatatumika maneno ya Kiswahili.')" maxlength="300" /></div><div class="col-md-6 order-first"><FormField name="address" type="textarea" rows="2" :form="contact" :label="t('Where KDTC is, in Swahili', 'KDTC ilipo, kwa Kiswahili')" :placeholder="t('Building, street, ward, district, region', 'Jengo, mtaa, kata, wilaya, mkoa')" maxlength="300" /></div><div class="col-md-6"><FormField name="map" type="url" :form="contact" :label="t('Google Maps link', 'Link ya Google Maps')" placeholder="https://maps.app.goo.gl/…" /></div><div class="col-12"><OfficeHours v-if="contact.data.week" :form="contact" /></div>
            <div class="col-md-4"><FormField name="phone" type="tel" :form="contact" :label="t('Phone', 'Simu')" placeholder="07XX XXX XXX" /></div><div class="col-md-4"><FormField name="whatsapp" type="tel" :form="contact" label="WhatsApp" placeholder="07XX XXX XXX" /></div><div class="col-md-4"><FormField name="email" type="email" :form="contact" :label="t('Email', 'Barua pepe')" /></div>
            <div class="col-12"><h3 class="h5 mb-1">{{ t('Support numbers', 'Namba za msaada') }}</h3><p class="small text-secondary mb-2">{{ t('One for each kind of help. Change it here and it changes everywhere visitors and members see it. If a topic has no number, the KDTC number above is used.', 'Moja kwa kila aina ya msaada. Ukibadili hapa, inabadilika kila mahali wageni na wanachama wanapoiona. Jambo lisilo na namba linatumia namba ya KDTC iliyo hapo juu.') }}</p>
                <div v-for="(l, i) in contact.data.lines" :key="i" class="line"><div class="row g-2"><div class="col-md-4"><label class="form-label" :for="`l-t${i}`">{{ t('Help with', 'Msaada wa') }}</label><select :id="`l-t${i}`" v-model="l.topic" class="form-select"><option v-for="(w, k) in TOPICS" :key="k" :value="k">{{ w() }}</option></select><input v-if="l.topic === 'other'" v-model="l.label" class="form-control mt-2" maxlength="80" :aria-label="t('What is it?', 'Ni jambo gani?')" :placeholder="t('What is it?', 'Ni jambo gani?')" required></div>
                    <div class="col-md-4"><label class="form-label" :for="`l-n${i}`">{{ t('Name of the person (optional)', 'Jina la mhusika (si lazima)') }}</label><input :id="`l-n${i}`" v-model="l.name" class="form-control" maxlength="120"></div><div class="col-md-4"><label class="form-label" :for="`l-p${i}`">{{ t('Number', 'Namba') }}</label><input :id="`l-p${i}`" v-model="l.phone" type="tel" class="form-control" :class="{ 'is-invalid': contact.errors[`lines.${i}.phone`] }" placeholder="07XX XXX XXX" required><div v-if="contact.errors[`lines.${i}.phone`]" class="invalid-feedback d-block">{{ contact.errors[`lines.${i}.phone`] }}</div></div></div>
                    <div class="d-flex flex-wrap align-items-center gap-3 mt-2"><div class="form-check"><input :id="`l-c${i}`" v-model="l.call" type="checkbox" class="form-check-input"><label :for="`l-c${i}`" class="form-check-label">{{ t('Calls', 'Kupiga simu') }}</label></div><div class="form-check"><input :id="`l-w${i}`" v-model="l.whatsapp" type="checkbox" class="form-check-input"><label :for="`l-w${i}`" class="form-check-label">WhatsApp</label></div><button type="button" class="btn btn-sm btn-outline-danger ms-auto" @click="contact.data.lines.splice(i, 1)">{{ t('Remove', 'Ondoa') }}</button></div></div>
                <button v-if="contact.data.lines.length < 15" type="button" class="btn btn-sm btn-outline-primary" @click="addLine">{{ t('Add a support number', 'Ongeza namba ya msaada') }}</button></div>
            <div class="col-md-4"><FormField name="facebook" type="url" :form="contact" label="Facebook" placeholder="https://" /></div><div class="col-md-4"><FormField name="instagram" type="url" :form="contact" label="Instagram" placeholder="https://" /></div><div class="col-md-4"><FormField name="youtube" type="url" :form="contact" label="YouTube" placeholder="https://" /></div></div>
            <p v-if="contact.problem || Object.keys(contact.errors).length" class="text-danger mb-0 mt-2">{{ contact.problem || Object.values(contact.errors)[0] }}</p><button class="btn btn-primary mt-3" :disabled="contact.sending">{{ t('Save the contacts', 'Hifadhi mawasiliano') }}</button></div></form>

        <div v-for="n in Object.keys(legal)" :key="n" class="card"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="card-title mb-1">{{ NAMES[n]() }}</h2><div class="small text-secondary">{{ (page.data.legal[n].own ? t('Your own text, ', 'Maandishi yako, ') : t('Draft that came with the system, ', 'Rasimu iliyokuja na mfumo, ')) + date(page.data.legal[n].on) }}</div></div><div class="d-flex gap-2"><a v-if="['terms', 'privacy'].includes(n)" class="btn btn-sm btn-outline-primary" :href="`/${n}`" target="_blank">{{ t('Open the page', 'Fungua ukurasa') }}</a><button class="btn btn-sm btn-primary" @click="open = open === n ? null : n">{{ open === n ? t('Hide', 'Ficha') : t('Change', 'Badili') }}</button></div></div>
            <form v-if="open === n" class="d-grid gap-3 mt-3" @submit.prevent="saveLegal(n)"><p class="small mb-0">{{ t('Paste or edit the text in both languages. Begin a heading with "## " and a list item with "- ".', 'Bandika au hariri maandishi kwa lugha zote mbili. Anza kichwa cha habari kwa "## " na kipengele cha orodha kwa "- ".') }}</p><div class="d-flex flex-wrap gap-2"><button v-for="[k, l] in [['sw', 'Kiswahili'], ['en', 'English']]" :key="k" type="button" class="btn btn-sm" :class="lang === k ? 'btn-dark' : 'btn-outline-primary'" @click="lang = k">{{ l }}</button><button type="button" class="btn btn-sm btn-outline-primary" @click="seeing = !seeing">{{ seeing ? t('Edit', 'Hariri') : t('Preview', 'Ona litakavyoonekana') }}</button></div>
                <LegalText v-if="seeing" :text="legal[n].data[lang]" /><FormField v-else :key="lang" :name="lang" type="textarea" rows="16" :form="legal[n]" :label="lang === 'sw' ? 'Kiswahili' : 'English'" maxlength="40000" required /><p v-if="legal[n].problem || legal[n].errors.sw || legal[n].errors.en" class="text-danger mb-0">{{ legal[n].problem || legal[n].errors.sw || legal[n].errors.en }}</p>
                <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="legal[n].sending">{{ t('Save', 'Hifadhi') }}</button><button v-if="page.data.legal[n].own" type="button" class="btn btn-outline-danger" @click="restore(n)">{{ t('Bring back the draft', 'Rudisha rasimu') }}</button></div></form></div></div>
        <ProgrammeSettings />
        <LeaderSettings />
        <FrontSettings />
        <InfoSettings />
        <AboutSettings />
        <NumberSettings /></template></div>
</template>

<style scoped>.line { border: 1px solid var(--bs-border-color); border-radius: .5rem; padding: .8rem; margin-bottom: .75rem; }</style>

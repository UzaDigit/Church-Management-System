<script setup>
import { computed, ref } from 'vue';
import { api, me, say, useForm, usePage } from '../store';
import { sharePdf } from '../share';
import { date, t } from '../i18n';
import CertificateCard from '../components/CertificateCard.vue';
import Certificate from '../components/Certificate.vue';
const page = usePage('certificates', { rows: [], year: 0, last: 0, mail: {}, sample: null, signed: true });
const q = ref(''); const unsent = ref(false); const viewing = ref(null); const example = ref(false); const sending = ref(null); const progress = ref(null); const failures = ref([]);
const rows = computed(() => page.data.rows.filter((r) => (!unsent.value || (!r.emailed && !r.whatsapp)) && `${r.name} ${r.number}`.toLowerCase().includes(q.value.toLowerCase())));
const queue = computed(() => page.data.rows.filter((r) => r.email && !r.emailed)); const noEmail = computed(() => page.data.rows.filter((r) => !r.email));
const words = (r) => `Shalom ${r.name}, hongera kwa kuhitimu Safari ya Kugundua Kusudi ya KDTC. Cheti chako namba ${r.number} kiko hapa: ${r.link}`;
const whatsapp = (r) => `https://wa.me/${r.phone.replace(/\D/g, '')}?text=${encodeURIComponent(words(r))}`;
const mailto = (r) => `mailto:${r.email}?subject=${encodeURIComponent('Cheti chako cha KDTC')}&body=${encodeURIComponent(words(r))}`;
const used = (r) => { api('POST', `certificates/${r.id}/whatsapp`).then(() => page.reload()).catch(() => {}); };
const sharing = ref(null);
const pdf = async (r) => { sharing.value = r.id; const text = `Shalom ${r.name}, hongera kwa kuhitimu Safari ya Kugundua Kusudi ya KDTC. Cheti chako namba ${r.number}.`; const sent = await sharePdf(r.id === 'sample' ? '/export/certificate-sample' : `/export/certificate/${r.id}`, `KDTC-cheti-${r.name.replace(/[^\p{L}\d]+/gu, '-')}.pdf`, text); sharing.value = null; if (sent && r.id !== 'sample') used(r); };
const sampleChat = computed(() => { const x = page.data.sample; return whatsapp({ ...x, phone: me.value.phone, link: t('(the link to the certificate comes here)', '(kiungo cha cheti kinakaa hapa)') }); });
const email = async (r) => { sending.value = r.id; try { say((await api('POST', `certificates/${r.id}/email`)).message); await page.reload(); } catch (e) { say(e.message); } finally { sending.value = null; } };
async function all() {
    const list = [...queue.value]; failures.value = []; progress.value = { done: 0, total: list.length };
    for (const r of list) { try { await api('POST', `certificates/${r.id}/email`); } catch (e) { failures.value.push(`${r.name}: ${e.message}`); if (failures.value.length >= 3 && failures.value.length === progress.value.done + 1) break; } progress.value.done += 1; }
    progress.value = null; await page.reload(); say(t(`${list.length - failures.value.length} sent`, `Vimetumwa: ${list.length - failures.value.length}`));
}
const naming = ref(null); const name = useForm({ name: '' }); const rename = (r) => { name.reset({ name: r.name }); naming.value = r; };
const saveName = async () => { if (await name.send('PUT', `certificates/${naming.value.id}`)) { naming.value = null; page.reload(); } };
const setting = ref(''); const first = useForm({ last: 0 }); const mail = useForm({ key: '', from: '', name: 'KDTC' });
const openSetting = (k) => { first.reset({ last: page.data.last }); mail.reset({ key: '', from: page.data.mail.from ?? '', name: page.data.mail.name ?? 'KDTC' }); setting.value = k; };
const saveFirst = async () => { if (await first.send('PUT', 'certificates/start')) { setting.value = ''; page.reload(); } };
const saveMail = async () => { if (await mail.send('PUT', 'certificates/mail')) { setting.value = ''; page.reload(); } };
const testing = ref(false); const test = async () => { testing.value = true; try { say((await api('POST', 'certificates/test')).message); } catch (e) { say(e.message); } finally { testing.value = false; } };
const nextNumber = computed(() => `KDTC/${page.data.year}/PDJ/${String(page.data.last + 1).padStart(3, '0')}`);
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Certificates', 'Vyeti') }}</h1><button class="btn btn-outline-primary" :disabled="!page.ready" @click="example = !example">{{ example ? t('Hide the example', 'Ficha mfano') : t('See an example', 'Ona mfano') }}</button></div>
        <p class="mb-0">{{ t('A certificate is made by itself the moment a member graduates. Here you check it and send it.', 'Cheti kinatengenezwa chenyewe mwanachama anapohitimu. Hapa unakihakiki na kukituma.') }}</p>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <section v-if="example && page.data.sample" class="card"><div class="card-body d-grid gap-3">
            <div class="note"><b>{{ t('Example.', 'Mfano.') }}</b> {{ t('Neema is not a real person. This is what happens to every member.', 'Neema si mtu halisi. Hivi ndivyo inavyokuwa kwa kila mwanachama.') }}</div>
            <div><b>{{ t('1. She takes the classes, and the operator ticks each one', '1. Anahudhuria madarasa, na Operator anaweka tiki kila darasa') }}</b><div class="steps mt-2"><i v-for="n in 10" :key="n">✓ {{ n }}</i></div></div>
            <div><b>{{ t('2. When the last week opens, the system gives the next number of the year', '2. Wiki ya mwisho ikifunguliwa, mfumo unatoa namba inayofuata ya mwaka') }}</b><div>{{ t('The next real one will be ', 'Namba halisi inayofuata ni ') }}<b class="num">{{ nextNumber }}</b></div></div>
            <div><b>{{ t('3. Her certificate is ready', '3. Cheti chake kiko tayari') }}</b><CertificateCard class="mt-2" :item="page.data.sample" sample /></div>
            <div><b>{{ t('4. You send it by email or WhatsApp', '4. Unamtumia kwa barua pepe au WhatsApp') }}</b><div class="d-flex flex-wrap gap-2 mt-2"><button class="btn btn-primary" :disabled="sharing === 'sample'" @click="pdf({ ...page.data.sample, id: 'sample' })">{{ sharing === 'sample' ? t('Preparing…', 'Inaandaa…') : t('Send the PDF on WhatsApp', 'Tuma PDF kwa WhatsApp') }}</button><a class="btn btn-primary" :href="sampleChat" target="_blank" rel="noopener">{{ t('WhatsApp message to me', 'Ujumbe wa WhatsApp kwangu') }}</a><button v-if="page.data.mail.ready" class="btn btn-outline-primary" :disabled="testing" @click="test">{{ testing ? t('Sending…', 'Inatuma…') : t('Email the example to me', 'Nitumie mfano kwa barua pepe') }}</button><button v-else class="btn btn-outline-primary" @click="openSetting('mail')">{{ t('Connect email first', 'Unganisha barua pepe kwanza') }}</button><a class="btn btn-outline-primary" href="/export/certificate-sample" target="_blank" rel="noopener">{{ t('Open the PDF', 'Fungua PDF') }}</a></div><p class="small mb-0 mt-2">{{ t('“Send the PDF” opens your phone’s list: choose WhatsApp, then the person. The message goes straight to the graduate’s number, with a link to the certificate.', '"Tuma PDF" inafungua orodha ya simu yako: chagua WhatsApp, kisha mtu. Ujumbe unaenda moja kwa moja kwenye namba ya mhitimu, ukiwa na kiungo cha cheti.') }}</p></div></div></section>

        <template v-if="page.ready">
            <p v-if="!page.data.signed" class="note mb-0">{{ t('The signatures are missing on this server, so certificates print without them.', 'Sahihi hazipo kwenye seva hii, hivyo vyeti vinatoka bila sahihi.') }}</p>
            <div class="card"><div class="card-body"><h2 class="card-title">{{ t('Send to everyone by email', 'Tuma kwa wote kwa barua pepe') }}</h2>
                <template v-if="page.data.mail.ready"><p class="mb-2">{{ queue.length ? t(`${queue.length} certificates have not been emailed yet.`, `Vyeti ${queue.length} bado havijatumwa kwa barua pepe.`) : t('Nothing is waiting to be emailed.', 'Hakuna cheti kinachosubiri kutumwa.') }}</p><button v-if="queue.length" class="btn btn-primary" :disabled="!!progress" @click="all">{{ progress ? t('Sending ', 'Inatuma ') + `${progress.done}/${progress.total}` : t(`Send all ${queue.length}`, `Tuma vyote ${queue.length}`) }}</button><p v-if="progress" class="small mb-0 mt-2">{{ t('Keep this page open.', 'Usifunge ukurasa huu.') }}</p></template>
                <p v-else class="mb-2">{{ t('First connect the email service. It takes a few minutes, once.', 'Kwanza unganisha huduma ya barua pepe. Inachukua dakika chache, mara moja tu.') }}</p>
                <ul v-if="failures.length" class="text-danger mb-0 mt-2"><li v-for="f in failures" :key="f">{{ f }}</li></ul>
                <p v-if="noEmail.length" class="small mb-0 mt-2"><b>{{ t('Without an email:', 'Hawana barua pepe:') }}</b> {{ noEmail.map((r) => r.name).join(', ') }}</p>
                <div class="d-flex flex-wrap gap-2 mt-3"><button class="btn btn-sm btn-outline-primary" @click="openSetting('mail')">{{ page.data.mail.ready ? t('Email settings', 'Mipangilio ya barua pepe') : t('Connect email', 'Unganisha barua pepe') }}</button><button class="btn btn-sm btn-outline-primary" @click="openSetting('number')">{{ t('Certificate numbers', 'Namba za vyeti') }}</button></div></div></div>

            <div v-if="page.data.rows.length" class="card"><div class="card-body"><input v-model="q" type="search" class="form-control mb-2" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Name or number', 'Jina au namba')"><div class="form-check mb-2"><input id="unsent" v-model="unsent" type="checkbox" class="form-check-input"><label for="unsent" class="form-check-label">{{ t('Only those not sent yet', 'Ambavyo havijatumwa tu') }}</label></div>
                <div v-for="r in rows" :key="r.id" class="list-row"><div><b>{{ r.name }}</b><div class="small text-secondary">{{ r.number }} · {{ date(r.awarded_on) }}</div><div class="small">{{ r.email ?? t('no email', 'hana barua pepe') }} · {{ r.phone }}</div><span v-if="r.emailed" class="badge b-ok me-1">{{ t('Emailed ', 'Barua pepe ') + date(r.emailed) }}</span><span v-if="r.whatsapp" class="badge b-ok">{{ t('WhatsApp ', 'WhatsApp ') + date(r.whatsapp) }}</span></div>
                    <div class="d-flex flex-wrap gap-2"><button class="btn btn-sm btn-outline-primary" @click="viewing = r">{{ t('View', 'Tazama') }}</button><template v-if="r.email"><button v-if="page.data.mail.ready" class="btn btn-sm btn-primary" :disabled="sending === r.id || !!progress" @click="email(r)">{{ sending === r.id ? t('Sending…', 'Inatuma…') : t('Email', 'Barua pepe') }}</button><a v-else class="btn btn-sm btn-primary" :href="mailto(r)">{{ t('Email', 'Barua pepe') }}</a></template><a class="btn btn-sm btn-primary" :href="whatsapp(r)" target="_blank" rel="noopener" @click="used(r)">WhatsApp</a><button class="btn btn-sm btn-primary" :disabled="sharing === r.id" @click="pdf(r)">{{ sharing === r.id ? t('Preparing…', 'Inaandaa…') : t('PDF on WhatsApp', 'PDF kwa WhatsApp') }}</button><button class="btn btn-sm btn-outline-primary" @click="rename(r)">{{ t('Correct the name', 'Sahihisha jina') }}</button></div></div>
                <p v-if="!rows.length" class="mb-0">{{ t('Nothing matches.', 'Hakuna kinacholingana.') }}</p></div></div>
            <p v-else class="mb-0">{{ t('Nobody has graduated yet. Tap “See an example” to see how it will be.', 'Bado hakuna aliyehitimu. Gusa "Ona mfano" uone itakavyokuwa.') }}</p>
        </template>

        <Certificate v-if="viewing" :item="viewing" @close="viewing = null" />
        <AppModal v-if="naming" :title="t('Name on the certificate', 'Jina kwenye cheti')" @close="naming = null"><form class="d-grid gap-3" @submit.prevent="saveName"><FormField name="name" :form="name" :label="t('Full name', 'Jina kamili')" maxlength="120" required :hint="t('The number stays the same. Send it again after correcting.', 'Namba haibadiliki. Tuma tena baada ya kusahihisha.')" /><button class="btn btn-primary" :disabled="name.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <AppModal v-if="setting === 'number'" :title="t('Certificate numbers', 'Namba za vyeti')" @close="setting = ''"><form class="d-grid gap-3" @submit.prevent="saveFirst"><p class="mb-0">{{ t(`If KDTC has already given certificates on paper in ${page.data.year}, write the last number. The system continues from there. Numbers start again from 001 each year.`, `Kama KDTC tayari imetoa vyeti vya karatasi mwaka ${page.data.year}, andika namba ya mwisho. Mfumo utaendelea kutoka hapo. Kila mwaka namba zinaanza tena 001.`) }}</p><FormField name="last" type="number" min="0" :form="first" :label="t('Last number given', 'Namba ya mwisho iliyotolewa')" required /><button class="btn btn-primary" :disabled="first.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <AppModal v-if="setting === 'mail'" :title="t('Email service', 'Huduma ya barua pepe')" @close="setting = ''"><form class="d-grid gap-3" autocomplete="off" @submit.prevent="saveMail"><ol class="mb-0 ps-3"><li>{{ t('Open a free account at brevo.com.', 'Fungua akaunti ya bure brevo.com.') }}</li><li>{{ t('Add and confirm the address KDTC will send from (Senders).', 'Ongeza na thibitisha anwani ambayo KDTC itatumia kutuma (Senders).') }}</li><li>{{ t('Create an API key (SMTP & API, then API keys) and paste it here.', 'Tengeneza API key (SMTP & API, kisha API keys) na uibandike hapa.') }}</li></ol>
            <FormField name="key" type="password" autocomplete="new-password" :form="mail" :label="t('API key', 'API key')" :hint="page.data.mail.ready ? t('Already saved. Leave empty to keep it.', 'Imeshahifadhiwa. Acha wazi kuibakiza.') : t('It is stored locked and is never shown again.', 'Inahifadhiwa kwa kufungwa na haionyeshwi tena.')" /><FormField name="from" type="email" :form="mail" :label="t('Send from', 'Barua pepe ya mtumaji')" required /><FormField name="name" :form="mail" :label="t('Sender name', 'Jina la mtumaji')" required /><p v-if="mail.problem" class="text-danger mb-0">{{ mail.problem }}</p><button class="btn btn-primary" :disabled="mail.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>
</template>

<style scoped>.note { background: #fbeac4; border-radius: .5rem; padding: .75rem 1rem; } .steps { display: grid; grid-template-columns: repeat(5, 1fr); gap: 4px; } .steps i { background: var(--k-gold); border-radius: 4px; text-align: center; font-style: normal; font-weight: 800; padding: .25rem 0; }</style>

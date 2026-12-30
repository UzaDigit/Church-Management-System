<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { act, useForm, usePage } from '../store';
import { asQuery, useDates } from '../dates';
import { t, tr } from '../i18n';
import MailSettings from '../components/MailSettings.vue';
/** The administrator chooses which notices also go by email, to which groups and people, and how many in a day. */
const page = usePage('emails', { mail: {}, groups: {}, sections: {}, events: [], setting: { on: true, limit: 0, events: {} }, today: 0, month: 0, by_event: {}, waiting: 0, people: [], log: [] });
const dates = useDates(); const sent = usePage(() => dates.value.from && `emails/log?${asQuery(dates.value)}`, []); watch(dates, sent.reload); const log = computed(() => (dates.value.from ? sent.data : page.data.log));
const connect = ref(false); const busy = ref(false);
const form = useForm({ on: true, limit: 250, events: {} });
const fresh = () => { form.reset({ on: page.data.setting.on, limit: page.data.setting.limit, events: Object.fromEntries(Object.entries(page.data.setting.events).map(([k, v]) => [k, [...v]])) }); };
watch(() => page.ready, (ready) => ready && fresh(), { immediate: true });
const same = (a, b) => a.length === b.length && a.every((x) => b.includes(x));
const changed = computed(() => page.ready && (form.data.on !== page.data.setting.on || Number(form.data.limit) !== page.data.setting.limit || page.data.events.some((e) => !same(form.data.events[e.key] ?? [], page.data.setting.events[e.key] ?? []))));
const has = (e, g) => form.data.events[e.key]?.includes(g);
const flip = (e, g) => { const now = form.data.events[e.key] ?? []; form.data.events[e.key] = has(e, g) ? now.filter((x) => x !== g) : [...now, g]; };
const preset = (pick) => page.data.events.forEach((e) => { form.data.events[e.key] = [...pick(e)]; });
const presets = [[() => t('Recommended', 'Zinazopendekezwa'), (e) => e.start], [() => t('Leaders only', 'Viongozi tu'), (e) => e.start.filter((g) => g !== 'member')], [() => t('Administrators only', 'Wasimamizi tu'), (e) => e.start.filter((g) => g === 'admin')], [() => t('Clear all', 'Ondoa zote'), () => []]];
const save = async () => { if (await form.send('PUT', 'emails')) { await page.reload(); fresh(); } };
const run = async (method, url, body) => { busy.value = true; await act(method, url, body); await page.reload(); busy.value = false; };
// People
const q = ref(''); const RULES = reactive([{ v: null, l: () => t('As their group', 'Kama kundi lake') }, { v: 'always', l: () => t('Always', 'Zote') }, { v: 'never', l: () => t('Never', 'Asitumiwe') }]);
const people = computed(() => { const s = q.value.trim().toLowerCase(); return page.data.people.filter((p) => (s ? p.name.toLowerCase().includes(s) : p.email_rule || p.role !== 'member')).slice(0, 30); });
const noEmail = computed(() => page.data.people.filter((p) => !p.has_email).length);
const STATUS = { sent: ['b-ok', () => t('Sent', 'Imetumwa')], sending: ['b-wait', () => t('Sending', 'Inatumwa')], failed: ['b-no', () => t('Failed', 'Imeshindikana')], held: ['b-wait', () => t('Over the limit', 'Imezidi kikomo')] };
const share = computed(() => Math.min(100, Math.round((page.data.today / Math.max(1, page.data.setting.limit)) * 100)));
</script>

<template>
    <div class="d-grid gap-4">
        <h1>{{ t('Email notifications', 'Taarifa za barua pepe') }}</h1>
        <p class="mb-0">{{ t('Every notice below always appears inside the app. Here you choose which ones also go by email, and to whom.', 'Kila taarifa hapa chini inaonekana ndani ya app siku zote. Hapa unachagua zipi ziende pia kwa barua pepe, na kwa nani.') }}</p>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.ready">
            <div class="card"><div class="card-body">
                <template v-if="page.data.mail.ready"><div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="card-title mb-1">{{ t('Sent today', 'Zilizotumwa leo') }}</h2><div class="fs-3 fw-bold">{{ page.data.today }} / {{ page.data.setting.limit }}</div></div><div class="text-secondary">{{ t('Last 30 days', 'Siku 30 zilizopita') }}<br><b class="fs-4 text-body">{{ page.data.month }}</b></div></div>
                    <div class="meter my-2" role="img" :aria-label="`${share}%`"><i :style="{ width: share + '%' }"></i></div><p class="small text-secondary mb-3">{{ t('Sent from ', 'Zinatumwa kutoka ') + page.data.mail.from }}</p></template>
                <template v-else><h2 class="card-title">{{ t('Email is not connected yet', 'Barua pepe bado haijaunganishwa') }}</h2><p>{{ t('Notices appear in the app only. Connect the email service once, and the choices below start working.', 'Taarifa zinaonekana ndani ya app tu. Unganisha huduma ya barua pepe mara moja, kisha chaguo za hapa chini zitaanza kufanya kazi.') }}</p></template>
                <div class="d-flex flex-wrap gap-2"><button class="btn" :class="page.data.mail.ready ? 'btn-outline-primary' : 'btn-primary'" @click="connect = true">{{ page.data.mail.ready ? t('Email settings', 'Mipangilio ya barua pepe') : t('Connect email', 'Unganisha barua pepe') }}</button><button v-if="page.data.mail.ready" class="btn btn-outline-primary" :disabled="busy" @click="run('POST', 'emails/test')">{{ t('Send me a test', 'Nitumie jaribio') }}</button><button v-if="page.data.mail.ready && page.data.waiting" class="btn btn-primary" :disabled="busy" @click="run('POST', 'emails/retry')">{{ t(`Send ${page.data.waiting} that did not go`, `Tuma ${page.data.waiting} ambazo hazikwenda`) }}</button></div></div></div>

            <form class="card" @submit.prevent="save"><div class="card-body d-grid gap-3">
                <h2 class="card-title mb-0">{{ t('Cost control', 'Kudhibiti gharama') }}</h2>
                <div class="form-check form-switch"><input id="f-on" v-model="form.data.on" type="checkbox" role="switch" class="form-check-input"><label for="f-on" class="form-check-label fw-bold">{{ t('Send notices by email', 'Tuma taarifa kwa barua pepe') }}</label></div>
                <div style="max-width: 320px"><FormField name="limit" type="number" min="1" :form="form" :label="t('Most emails in one day', 'Kikomo cha barua pepe kwa siku')" :hint="t('Above this, notices stay in the app only. Certificates you send yourself are counted but not stopped.', 'Zikizidi hapo, taarifa zinabaki ndani ya app tu. Vyeti unavyotuma mwenyewe vinahesabiwa lakini havizuiwi.')" required /></div>
                <div><h2 class="card-title">{{ t('Who gets what', 'Nani anapata nini') }}</h2><p class="small text-secondary mb-2">{{ t('Tap a group to turn its email on or off. Each person only gets what concerns them.', 'Gusa kundi kuwasha au kuzima barua pepe yake. Kila mtu anapata yanayomhusu tu.') }}</p><div class="d-flex flex-wrap gap-2"><button v-for="(p, i) in presets" :key="i" type="button" class="btn btn-sm btn-outline-primary" @click="preset(p[1])">{{ p[0]() }}</button></div></div>
                <div v-for="(s, key) in page.data.sections" :key="key"><h3 class="h5 mb-1">{{ t(s.en, s.sw) }}</h3>
                    <div v-for="e in page.data.events.filter((x) => x.in === key)" :key="e.key" class="event"><div><b>{{ t(e.en, e.sw) }}</b><span v-if="page.data.by_event[e.key]" class="small text-secondary"> · {{ t(`${page.data.by_event[e.key]} in 30 days`, `${page.data.by_event[e.key]} kwa siku 30`) }}</span></div>
                        <div class="d-flex flex-wrap gap-1"><button v-for="g in e.to" :key="g" type="button" class="chip" :class="{ on: has(e, g) }" :aria-pressed="has(e, g)" @click="flip(e, g)">{{ has(e, g) ? '✓ ' : '' }}{{ t(page.data.groups[g].en, page.data.groups[g].sw) }}</button></div></div></div>
                <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p>
                <div class="save" :class="{ show: changed }"><button class="btn btn-primary" :disabled="form.sending || !changed">{{ t('Save the choices', 'Hifadhi chaguo') }}</button><button v-if="changed" type="button" class="btn btn-outline-primary" @click="fresh">{{ t('Undo', 'Rudisha') }}</button></div></div></form>

            <div class="card"><div class="card-body"><h2 class="card-title">{{ t('One person at a time', 'Mtu mmoja mmoja') }}</h2><p class="small text-secondary">{{ t('For a person who should get everything that concerns them, or nothing, whatever their group.', 'Kwa mtu anayetakiwa kupata yote yanayomhusu, au asipate kabisa, bila kujali kundi lake.') }}</p>
                <input v-model="q" type="search" class="form-control mb-2" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Name of any member', 'Jina la mwanachama yeyote')">
                <div v-for="p in people" :key="p.id" class="list-row"><div><b>{{ p.name }}</b><div class="small text-secondary">{{ t(page.data.groups[p.role].en, page.data.groups[p.role].sw) }}</div><span v-if="!p.has_email" class="badge b-no">{{ t('no email address', 'hana barua pepe') }}</span><span v-else-if="!p.wants_email" class="badge b-plain">{{ t('switched them off', 'amezizima mwenyewe') }}</span></div>
                    <select class="form-select form-select-sm" style="width: auto" :aria-label="p.name" :value="p.email_rule ?? ''" :disabled="busy" @change="run('PUT', `emails/${p.id}`, { email_rule: $event.target.value || null })"><option v-for="r in RULES" :key="r.v ?? ''" :value="r.v ?? ''">{{ r.l() }}</option></select></div>
                <p v-if="!people.length" class="mb-0">{{ t('Nobody found.', 'Hakuna aliyepatikana.') }}</p><p v-if="noEmail" class="small mt-2 mb-0">{{ t(`${noEmail} active people have no email address, so they see notices in the app only.`, `Watu ${noEmail} hawana barua pepe, hivyo wanaona taarifa ndani ya app tu.`) }}</p></div></div>

            <div class="card"><div class="card-body"><h2 class="card-title">{{ t('Latest emails', 'Barua pepe za karibuni') }}</h2><DateRange v-model="dates" class="mb-2" /><p v-if="sent.problem" class="text-danger">{{ sent.problem }}</p>
                <div v-for="e in log" :key="e.id" class="list-row"><div style="min-width: 0"><b>{{ e.name }}</b><div class="small" style="overflow-wrap: anywhere">{{ e.text_sw ? tr(e, 'text') : t('Certificate', 'Cheti') }}</div><div class="small text-secondary">{{ e.at }} · {{ e.to }}</div><div v-if="e.problem" class="small text-danger">{{ e.problem }}</div></div><span class="badge" :class="STATUS[e.status][0]">{{ STATUS[e.status][1]() }}</span></div>
                <p v-if="!log.length" class="mb-0">{{ dates.from ? t('Nothing in this period.', 'Hakuna kitu kipindi hiki.') : t('No email has been sent yet.', 'Bado hakuna barua pepe iliyotumwa.') }}</p></div></div>
        </template>
        <MailSettings v-if="connect" :mail="page.data.mail" @close="connect = false" @saved="connect = false; page.reload()" />
    </div>
</template>

<style scoped>
.meter { height: 10px; background: var(--c-soft); border-radius: 5px; overflow: hidden; } .meter i { display: block; height: 100%; background: var(--k-gold); }
.event { display: grid; gap: .4rem; padding: .7rem 0; border-top: 1px solid var(--bs-border-color); } .chip { min-height: 40px; padding: .25rem .8rem; border: 1px solid var(--t-act); border-radius: 20px; background: none; color: var(--t-act); font-weight: 700; } .chip.on { background: #1F6B61; color: #fff; }
.save { display: flex; gap: .5rem; } .save.show { position: sticky; bottom: 66px; z-index: 5; background: var(--c-card); padding: .6rem 0; border-top: 1px solid var(--bs-border-color); }
@media (min-width: 768px) { .event { grid-template-columns: 1fr auto; align-items: center; } } @media (min-width: 992px) { .save.show { bottom: 0; } }
</style>

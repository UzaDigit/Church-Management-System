<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { act, useForm, usePage } from '../store';
import { asQuery, useDates } from '../dates';
import { money, t, tr } from '../i18n';
/** The administrator chooses which notices also go by email or by SMS, to which groups and people, and how many in a day. The slot is the window that connects the sender. */
const props = defineProps({ kind: String }); const sms = props.kind === 'sms';
const W = computed(() => (sms ? {
    title: t('SMS notifications', 'Taarifa za SMS'), about: t('Every notice below always appears inside the app. Here you choose which ones also go by SMS, and to whom. Each SMS costs money.', 'Kila taarifa hapa chini inaonekana ndani ya app siku zote. Hapa unachagua zipi ziende pia kwa SMS, na kwa nani. Kila SMS inagharimu fedha.'),
    none: t('SMS is not connected yet', 'SMS bado haijaunganishwa'), why: t('KDTC needs its own account at an SMS company, for example Beem, NextSMS or Africa’s Talking. Connect it once, and the choices below start working.', 'KDTC inahitaji akaunti yake kwenye kampuni ya SMS, mfano Beem, NextSMS au Africa’s Talking. Iunganishe mara moja, kisha chaguo za hapa chini zitaanza kufanya kazi.'),
    settings: t('SMS settings', 'Mipangilio ya SMS'), connect: t('Connect SMS', 'Unganisha SMS'), on: t('Send notices by SMS', 'Tuma taarifa kwa SMS'), most: t('Most SMS in one day', 'Kikomo cha SMS kwa siku'), over: t('Above this, notices stay in the app only. A few are always kept for password codes.', 'Zikizidi hapo, taarifa zinabaki ndani ya app tu. Chache zinatunzwa siku zote kwa namba za nenosiri.'),
    tap: t('Tap a group to turn its SMS on or off. Each person only gets what concerns them.', 'Gusa kundi kuwasha au kuzima SMS yake. Kila mtu anapata yanayomhusu tu.'), no: t('no phone number', 'hana namba ya simu'), latest: t('Latest SMS', 'SMS za karibuni'), empty: t('No SMS has been sent yet.', 'Bado hakuna SMS iliyotumwa.'), missing: (n) => t(`${n} active people have no phone number, so they see notices in the app only.`, `Watu ${n} hawana namba ya simu, hivyo wanaona taarifa ndani ya app tu.`),
} : {
    title: t('Email notifications', 'Taarifa za barua pepe'), about: t('Every notice below always appears inside the app. Here you choose which ones also go by email, and to whom.', 'Kila taarifa hapa chini inaonekana ndani ya app siku zote. Hapa unachagua zipi ziende pia kwa barua pepe, na kwa nani.'),
    none: t('Email is not connected yet', 'Barua pepe bado haijaunganishwa'), why: t('Notices appear in the app only. Connect the email service once, and the choices below start working.', 'Taarifa zinaonekana ndani ya app tu. Unganisha huduma ya barua pepe mara moja, kisha chaguo za hapa chini zitaanza kufanya kazi.'),
    settings: t('Email settings', 'Mipangilio ya barua pepe'), connect: t('Connect email', 'Unganisha barua pepe'), on: t('Send notices by email', 'Tuma taarifa kwa barua pepe'), most: t('Most emails in one day', 'Kikomo cha barua pepe kwa siku'), over: t('Above this, notices stay in the app only. Certificates you send yourself are counted but not stopped.', 'Zikizidi hapo, taarifa zinabaki ndani ya app tu. Vyeti unavyotuma mwenyewe vinahesabiwa lakini havizuiwi.'),
    tap: t('Tap a group to turn its email on or off. Each person only gets what concerns them.', 'Gusa kundi kuwasha au kuzima barua pepe yake. Kila mtu anapata yanayomhusu tu.'), no: t('no email address', 'hana barua pepe'), latest: t('Latest emails', 'Barua pepe za karibuni'), empty: W.empty, missing: (n) => t(`${n} active people have no email address, so they see notices in the app only.`, `Watu ${n} hawana barua pepe, hivyo wanaona taarifa ndani ya app tu.`),
}));
const page = usePage(props.kind, { groups: {}, sections: {}, events: [], setting: { on: true, limit: 0, events: {} }, today: 0, month: 0, by_event: {}, waiting: 0, people: [], log: [] });
const dates = useDates(); const sent = usePage(() => dates.value.from && `${props.kind}/log?${asQuery(dates.value)}`, []); watch(dates, sent.reload); const log = computed(() => (dates.value.from ? sent.data : page.data.log));
const sender = computed(() => page.data.mail ?? page.data.sms ?? {}); const people_ = computed(() => (sms ? page.data.people : page.data.people.map((p) => ({ ...p, rule: p.email_rule, wants: p.wants_email, has: p.has_email }))));
const connect = ref(false); const busy = ref(false);
const EXTRA = sms ? ['lang', 'parts', 'price'] : []; const isOn = () => (sms ? page.data.setting.notices : page.data.setting.on);
const form = useForm({ on: true, limit: 250, events: {}, ...(sms ? { lang: 'sw', parts: 1, price: null } : {}) });
const fresh = () => { form.reset({ ...Object.fromEntries(EXTRA.map((k) => [k, page.data.setting[k]])), on: isOn(), limit: page.data.setting.limit, events: Object.fromEntries(Object.entries(page.data.setting.events).map(([k, v]) => [k, [...v]])) }); };
watch(() => page.ready, (ready) => ready && fresh(), { immediate: true });
const same = (a, b) => a.length === b.length && a.every((x) => b.includes(x));
const changed = computed(() => page.ready && (form.data.on !== isOn() || EXTRA.some((k) => (form.data[k] || null) != (page.data.setting[k] || null)) || Number(form.data.limit) !== page.data.setting.limit || page.data.events.some((e) => !same(form.data.events[e.key] ?? [], page.data.setting.events[e.key] ?? []))));
const has = (e, g) => form.data.events[e.key]?.includes(g);
const flip = (e, g) => { const now = form.data.events[e.key] ?? []; form.data.events[e.key] = has(e, g) ? now.filter((x) => x !== g) : [...now, g]; };
const preset = (pick) => page.data.events.forEach((e) => { form.data.events[e.key] = [...pick(e)]; });
const presets = [[() => t('Recommended', 'Zinazopendekezwa'), (e) => e.start], [() => t('Leaders only', 'Viongozi tu'), (e) => e.start.filter((g) => g !== 'member')], [() => t('Administrators only', 'Wasimamizi tu'), (e) => e.start.filter((g) => g === 'admin')], [() => t('Clear all', 'Ondoa zote'), () => []]];
const save = async () => { if (sms) form.data.price ||= null; if (await form.send('PUT', props.kind)) { await page.reload(); fresh(); } };
const run = async (method, url, body) => { busy.value = true; await act(method, url, body); await page.reload(); busy.value = false; };
// People
const q = ref(''); const RULES = reactive([{ v: null, l: () => t('As their group', 'Kama kundi lake') }, { v: 'always', l: () => t('Always', 'Zote') }, { v: 'never', l: () => t('Never', 'Asitumiwe') }]);
const people = computed(() => { const s = q.value.trim().toLowerCase(); return people_.value.filter((p) => (s ? p.name.toLowerCase().includes(s) : p.rule || p.role !== 'member')).slice(0, 30); });
const missing = computed(() => people_.value.filter((p) => !p.has).length); const reach = computed(() => people_.value.filter((p) => p.has && p.wants && p.rule !== 'never').length);
const cost = (n) => (sms && Number(page.data.setting.price) ? ` · ${money(Math.round(n * page.data.setting.price))}` : '');
const OWN = { code: () => t('Password or phone code', 'Namba ya siri'), test: () => t('Test', 'Jaribio'), certificate: () => t('Certificate', 'Cheti') };
const said = (e) => e.text ?? (e.text_sw ? tr(e, 'text') : (OWN[e.event]?.() ?? ''));
const STATUS = { sent: ['b-ok', () => t('Sent', 'Imetumwa')], sending: ['b-wait', () => t('Sending', 'Inatumwa')], failed: ['b-no', () => t('Failed', 'Imeshindikana')], held: ['b-wait', () => t('Over the limit', 'Imezidi kikomo')] };
const share = computed(() => Math.min(100, Math.round((page.data.today / Math.max(1, page.data.setting.limit)) * 100)));
</script>

<template>
    <div class="d-grid gap-4">
        <h1>{{ W.title }}</h1>
        <p class="mb-0">{{ W.about }}</p>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.ready">
            <div class="card"><div class="card-body">
                <template v-if="sender.ready"><div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="card-title mb-1">{{ t('Sent today', 'Zilizotumwa leo') }}</h2><div class="fig">{{ page.data.today }} / {{ page.data.setting.limit }}<small>{{ cost(page.data.today) }}</small></div></div><div class="text-secondary">{{ t('Last 30 days', 'Siku 30 zilizopita') }}<br><b class="fig text-body">{{ page.data.month }}<small>{{ cost(page.data.month) }}</small></b></div></div>
                    <div class="meter my-2" role="img" :aria-label="`${share}%`"><i :style="{ width: share + '%' }"></i></div><p v-if="sender.from" class="small text-secondary mb-3">{{ t('Sent from ', 'Zinatumwa kutoka ') + sender.from }}</p></template>
                <template v-else><h2 class="card-title">{{ W.none }}</h2><p>{{ W.why }}</p></template>
                <div class="d-flex flex-wrap gap-2"><button class="btn" :class="sender.ready ? 'btn-outline-primary' : 'btn-primary'" @click="connect = true">{{ sender.ready ? W.settings : W.connect }}</button><button v-if="sender.ready" class="btn btn-outline-primary" :disabled="busy" @click="run('POST', `${kind}/test`)">{{ t('Send me a test', 'Nitumie jaribio') }}</button><button v-if="sender.ready && page.data.waiting" class="btn btn-primary" :disabled="busy" @click="run('POST', `${kind}/retry`)">{{ t(`Send ${page.data.waiting} that did not go`, `Tuma ${page.data.waiting} ambazo hazikwenda`) }}</button></div></div></div>

            <form class="card" @submit.prevent="save"><div class="card-body d-grid gap-3">
                <h2 class="card-title mb-0">{{ t('Cost control', 'Kudhibiti gharama') }}</h2>
                <div class="form-check form-switch"><input id="f-on" v-model="form.data.on" type="checkbox" role="switch" class="form-check-input"><label for="f-on" class="form-check-label fw-bold">{{ W.on }}</label></div>
                <div class="ways"><FormField name="limit" type="number" min="1" :form="form" :label="W.most" :hint="W.over" required />
                    <template v-if="sms"><FormField name="price" type="number" inputmode="decimal" min="0" step="any" :form="form" :label="t('Price of one SMS (TZS)', 'Bei ya SMS moja (TZS)')" :hint="t('From your company. Used only to show what it costs.', 'Kutoka kwa kampuni yako. Inatumika kuonyesha gharama tu.')" /><FormField name="lang" :form="form" :label="t('Language of the SMS', 'Lugha ya SMS')" :options="[{ value: 'sw', label: 'Kiswahili' }, { value: 'en', label: 'English' }]" /><FormField name="parts" :form="form" :label="t('Longest SMS', 'Urefu wa SMS')" :options="[{ value: 1, label: t('One SMS, 160 letters', 'SMS moja, herufi 160') }, { value: 2, label: t('Two SMS, 306 letters', 'SMS mbili, herufi 306') }]" :hint="t('A longer notice is cut, and the rest is read in the app.', 'Taarifa ndefu inakatwa, na inayobaki inasomwa kwenye app.')" /></template></div>
                <p v-if="sms" class="note mb-0">{{ t(`One SMS to everyone goes to ${reach} people`, `SMS moja kwa wote inakwenda kwa watu ${reach}`) }}{{ cost(reach) }}. {{ t('Notices marked “private” never show a name or a reason, because an SMS is seen on a locked phone.', 'Taarifa zenye alama “ya siri” hazionyeshi jina wala sababu, kwa sababu SMS inaonekana hata simu ikiwa imefungwa.') }}</p>
                <div><h2 class="card-title">{{ t('Who gets what', 'Nani anapata nini') }}</h2><p class="small text-secondary mb-2">{{ W.tap }}</p><div class="d-flex flex-wrap gap-2"><button v-for="(p, i) in presets" :key="i" type="button" class="btn btn-sm btn-outline-primary" @click="preset(p[1])">{{ p[0]() }}</button></div></div>
                <div v-for="(s, key) in page.data.sections" :key="key"><h3 class="h5 mb-1">{{ t(s.en, s.sw) }}</h3>
                    <div v-for="e in page.data.events.filter((x) => x.in === key)" :key="e.key" class="event"><div><b>{{ t(e.en, e.sw) }}</b><span v-if="e.quiet" class="badge b-plain ms-1">{{ t('private', 'ya siri') }}</span><span v-if="page.data.by_event[e.key]" class="small text-secondary"> · {{ t(`${page.data.by_event[e.key]} in 30 days`, `${page.data.by_event[e.key]} kwa siku 30`) }}</span></div>
                        <div class="d-flex flex-wrap gap-1"><button v-for="g in e.to" :key="g" type="button" class="chip" :class="{ on: has(e, g) }" :aria-pressed="has(e, g)" @click="flip(e, g)">{{ has(e, g) ? '✓ ' : '' }}{{ t(page.data.groups[g].en, page.data.groups[g].sw) }}</button></div></div></div>
                <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p>
                <div class="save" :class="{ show: changed }"><button class="btn btn-primary" :disabled="form.sending || !changed">{{ t('Save the choices', 'Hifadhi chaguo') }}</button><button v-if="changed" type="button" class="btn btn-outline-primary" @click="fresh">{{ t('Undo', 'Rudisha') }}</button></div></div></form>

            <div class="card"><div class="card-body"><h2 class="card-title">{{ t('One person at a time', 'Mtu mmoja mmoja') }}</h2><p class="small text-secondary">{{ t('For a person who should get everything that concerns them, or nothing, whatever their group.', 'Kwa mtu anayetakiwa kupata yote yanayomhusu, au asipate kabisa, bila kujali kundi lake.') }}</p>
                <input v-model="q" type="search" class="form-control mb-2" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Name of any member', 'Jina la mwanachama yeyote')">
                <div v-for="p in people" :key="p.id" class="list-row"><div><b>{{ p.name }}</b><div class="small text-secondary">{{ t(page.data.groups[p.role].en, page.data.groups[p.role].sw) }}</div><span v-if="!p.has" class="badge b-no">{{ W.no }}</span><span v-else-if="!p.wants" class="badge b-plain">{{ t('switched them off', 'amezizima mwenyewe') }}</span></div>
                    <select class="form-select form-select-sm" style="width: auto" :aria-label="p.name" :value="p.rule ?? ''" :disabled="busy" @change="run('PUT', `${kind}/${p.id}`, { [sms ? 'sms_rule' : 'email_rule']: $event.target.value || null })"><option v-for="r in RULES" :key="r.v ?? ''" :value="r.v ?? ''">{{ r.l() }}</option></select></div>
                <p v-if="!people.length" class="mb-0">{{ t('Nobody found.', 'Hakuna aliyepatikana.') }}</p><p v-if="missing" class="small mt-2 mb-0">{{ W.missing(missing) }}</p></div></div>

            <div class="card"><div class="card-body"><h2 class="card-title">{{ W.latest }}</h2><DateRange v-model="dates" class="mb-2" /><p v-if="sent.problem" class="text-danger">{{ sent.problem }}</p>
                <div v-for="e in log" :key="e.id" class="list-row"><div style="min-width: 0"><b>{{ e.name }}</b><div class="small" style="overflow-wrap: anywhere">{{ said(e) }}</div><div class="small text-secondary">{{ e.at }} · {{ e.to }}</div><div v-if="e.problem" class="small text-danger">{{ e.problem }}</div></div><span class="badge" :class="STATUS[e.status][0]">{{ STATUS[e.status][1]() }}</span></div>
                <p v-if="!log.length" class="mb-0">{{ dates.from ? t('Nothing in this period.', 'Hakuna kitu kipindi hiki.') : t('No email has been sent yet.', 'Bado hakuna barua pepe iliyotumwa.') }}</p></div></div>
        </template>
        <slot v-if="connect" :sender="sender" :close="() => { connect = false; }" :saved="() => { connect = false; page.reload(); }" />
    </div>
</template>

<style scoped>
.fig { font-size: 1.5rem; font-weight: 900; line-height: 1.2; } .fig small { font-size: .95rem; font-weight: 700; color: var(--t-dim); } .ways { display: grid; gap: 1rem; } @media (min-width: 768px) { .ways { grid-template-columns: repeat(2, minmax(0, 340px)); } } .note { padding: .7rem .9rem; border-radius: .6rem; background: var(--c-note); }
.meter { height: 10px; background: var(--c-soft); border-radius: 5px; overflow: hidden; } .meter i { display: block; height: 100%; background: var(--k-gold); }
.event { display: grid; gap: .4rem; padding: .7rem 0; border-top: 1px solid var(--bs-border-color); } .chip { min-height: 40px; padding: .25rem .8rem; border: 1px solid var(--t-act); border-radius: 20px; background: none; color: var(--t-act); font-weight: 700; } .chip.on { background: #1F6B61; color: #fff; }
.save { display: flex; gap: .5rem; } .save.show { position: sticky; bottom: 66px; z-index: 5; background: var(--c-card); padding: .6rem 0; border-top: 1px solid var(--bs-border-color); }
@media (min-width: 768px) { .event { grid-template-columns: 1fr auto; align-items: center; } } @media (min-width: 992px) { .save.show { bottom: 0; } }
</style>

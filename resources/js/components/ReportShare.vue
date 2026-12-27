<script setup>
import { computed, ref } from 'vue';
import { act, ask, say, store, usePage } from '../store';
import { ROLES } from '../labels';
import { date, t, tr } from '../i18n';
import Icon from './Icon.vue';
import ReportParts from './ReportParts.vue';
/** The administrator chooses parts, then people, then how to tell them. Everyone logs in to read. */
const props = defineProps({ period: Object, title: String, start: Array });
const query = new URLSearchParams(props.period).toString();
const page = usePage(`kdtc-report/shares?${query}`, { parts: [], people: [], shares: [], mail_ready: false, link: null });
const parts = ref([...props.start]); const picked = ref([]); const email = ref(true); const q = ref(''); const group = ref('all');
const box = ref(null);
const GROUPS = computed(() => [{ value: 'all', label: t('All members', 'Wanachama wote') }, { value: 'leaders', label: t('All leaders', 'Viongozi wote') }, ...store.state.departments.map((d) => ({ value: d.id, label: tr(d) }))]);
const shown = computed(() => page.data.people.filter((p) => (group.value === 'all' || (group.value === 'leaders' ? p.role !== 'member' : p.department_id === group.value)) && `${p.name} ${p.phone}`.toLowerCase().includes(q.value.trim().toLowerCase())));
const allShown = computed(() => shown.value.length > 0 && shown.value.every((p) => picked.value.includes(p.id)));
const pickAll = () => { const ids = shown.value.map((p) => p.id); picked.value = allShown.value ? picked.value.filter((id) => !ids.includes(id)) : [...new Set([...picked.value, ...ids])]; };
const withMail = computed(() => page.data.people.filter((p) => picked.value.includes(p.id) && p.email).length);
const has = (id) => page.data.shares.some((s) => s.user_id === id);
const share = async () => { if (await act('POST', 'kdtc-report/shares', { ...props.period, members: picked.value, parts: parts.value, email: email.value && page.data.mail_ready })) { picked.value = []; await page.reload(); document.getElementById('readers')?.scrollIntoView({ behavior: 'smooth' }); } };
const change = (s) => { parts.value = [...s.parts]; picked.value = [s.user_id]; box.value.scrollIntoView({ behavior: 'smooth' }); };
const mail = async (s) => { if (await act('POST', `kdtc-report/shares/${s.id}/email`)) page.reload(); };
const stop = async (s) => { if (await ask(t(`Stop sharing this report with ${s.name}?`, `Uache kumshirikisha ${s.name} ripoti hii?`))) { await act('DELETE', `kdtc-report/shares/${s.id}`); page.reload(); } };
const words = (name) => t(`Shalom${name ? ` ${name}` : ''}, the KDTC ${props.title} has been shared with you. Read it here: ${page.data.link}\nLog in with your phone number and password.`, `Shalom${name ? ` ${name}` : ''}, umeshirikishwa ${props.title} ya KDTC. Isome hapa: ${page.data.link}\nIngia kwa namba yako ya simu na nenosiri.`);
const wa = (s) => `https://wa.me/${s.phone.replace(/\D/g, '')}?text=${encodeURIComponent(words(s.name))}`;
const used = (s) => { act('POST', `kdtc-report/shares/${s.id}/whatsapp`).then(() => page.reload()); };
const copy = async () => { try { await navigator.clipboard.writeText(words('')); say(t('Copied', 'Imenakiliwa')); } catch { say(page.data.link); } };
const label = (s) => (s.parts.length === page.data.parts.length ? t('The whole report', 'Ripoti nzima') : s.parts.length === page.data.parts.length - 1 && !s.parts.includes('finance') ? t('Everything except money', 'Zote isipokuwa fedha') : page.data.parts.filter((p) => s.parts.includes(p.key)).map((p) => t(p.en, p.sw)).join(', '));
</script>

<template>
    <div class="card"><div ref="box" class="card-body d-grid gap-4 top"><div><h2 class="h4 mb-1">{{ t('Share: ', 'Shirikisha: ') }}{{ title }}</h2><p class="text-secondary mb-0">{{ t('Each person logs in and sees only the parts you choose. A link sent on to someone else opens nothing.', 'Kila mtu anaingia kwa akaunti yake na kuona sehemu ulizochagua tu. Link ikitumwa kwa mtu mwingine haitafunguka.') }}</p></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <section><h3 class="h5">{{ t('1. Parts they may see', '1. Sehemu watakazoona') }}</h3><ReportParts v-model="parts" :all="page.data.parts" /></section>
        <section><h3 class="h5">{{ t('2. Who may see it', '2. Nani aione') }}</h3><div class="row g-2 mb-2"><div class="col-sm-6"><input v-model="q" type="search" class="form-control" :placeholder="t('Search a name or phone', 'Tafuta jina au simu')" :aria-label="t('Search a name or phone', 'Tafuta jina au simu')"></div><div class="col-sm-6"><select v-model="group" class="form-select" :aria-label="t('Group', 'Kundi')"><option v-for="g in GROUPS" :key="g.value" :value="g.value">{{ g.label }}</option></select></div></div>
            <button v-if="shown.length" type="button" class="btn btn-sm btn-outline-primary mb-2" @click="pickAll">{{ allShown ? t('Remove these ', 'Ondoa hawa ') + shown.length : t('Choose all these ', 'Chagua hawa wote ') + shown.length }}</button>
            <div class="people"><label v-for="p in shown" :key="p.id"><input v-model="picked" type="checkbox" class="form-check-input" :value="p.id"><span><b>{{ p.name }}</b><small>{{ [p.role !== 'member' && ROLES[p.role]?.(), p.phone, p.email ? null : t('no email', 'hana barua pepe')].filter(Boolean).join(' · ') }}</small></span><em v-if="has(p.id)">{{ t('Already sees it', 'Tayari anaiona') }}</em></label><p v-if="page.ready && !shown.length" class="text-secondary p-3 mb-0">{{ t('Nobody found.', 'Hakuna aliyepatikana.') }}</p></div></section>
        <section><h3 class="h5">{{ t('3. How they are told', '3. Watajulishwaje') }}</h3><p class="mb-2">{{ t('Everyone gets a notice inside the app.', 'Kila mmoja atapata taarifa ndani ya mfumo.') }}</p>
            <div v-if="page.data.mail_ready" class="form-check"><input id="rs-mail" v-model="email" type="checkbox" class="form-check-input"><label for="rs-mail" class="form-check-label">{{ t('Send an email too', 'Tuma na barua pepe') }}<template v-if="picked.length"> ({{ withMail }}/{{ picked.length }} {{ t('have one', 'wanayo') }})</template></label></div><p v-else-if="page.ready" class="mb-2">{{ t('Email is not connected yet.', 'Barua pepe bado haijaunganishwa.') }} <RouterLink to="/app/emails">{{ t('Connect it', 'Iunganishe') }}</RouterLink></p>
            <p class="small text-secondary mb-0">{{ t('WhatsApp: after sharing, press the WhatsApp button beside each name.', 'WhatsApp: ukishashirikisha, bonyeza kitufe cha WhatsApp kando ya kila jina.') }}</p></section>
        <div><button type="button" class="btn btn-primary btn-lg" :disabled="store.busy || !parts.length || !picked.length" @click="share">{{ picked.length ? t(`Share with ${picked.length}`, `Shirikisha watu ${picked.length}`) : t('Choose people first', 'Chagua watu kwanza') }}</button></div>

        <section v-if="page.data.shares.length" id="readers"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><h3 class="h5 mb-0">{{ t('Who sees this report', 'Wanaoona ripoti hii') }} ({{ page.data.shares.length }})</h3><button type="button" class="btn btn-sm btn-outline-primary" @click="copy">{{ t('Copy the message for a group', 'Nakili ujumbe wa kundi') }}</button></div>
            <div v-for="s in page.data.shares" :key="s.id" class="reader"><div><b>{{ s.name }}</b> <span v-if="!s.active" class="badge b-no">{{ t('Not active', 'Si hai') }}</span><span v-else :class="['badge', s.opened ? 'b-ok' : 'b-wait']">{{ s.opened ? t('Read on ', 'Ameisoma ') + date(s.opened) : t('Not opened yet', 'Bado hajaifungua') }}</span><div class="small text-secondary">{{ label(s) }}</div><div v-if="s.emailed || s.whatsapp" class="small">{{ [s.emailed && t('Email ', 'Barua pepe ') + date(s.emailed), s.whatsapp && 'WhatsApp ' + date(s.whatsapp)].filter(Boolean).join(' · ') }}</div></div>
                <div class="acts"><a class="btn btn-sm btn-primary wa" :href="wa(s)" target="_blank" rel="noopener" @click="used(s)"><Icon name="whatsapp" :size="17" /> WhatsApp</a><button v-if="s.email && page.data.mail_ready" type="button" class="btn btn-sm btn-primary" :disabled="store.busy" @click="mail(s)">{{ t('Email', 'Barua pepe') }}</button><button type="button" class="btn btn-sm btn-outline-primary" @click="change(s)">{{ t('Change parts', 'Badili sehemu') }}</button><button type="button" class="btn btn-sm btn-outline-danger" @click="stop(s)">{{ t('Remove', 'Ondoa') }}</button></div></div></section>
    </div></div>
</template>

<style scoped>
.top, #readers { scroll-margin-top: 76px; } .people { max-height: 330px; overflow: auto; border: 1px solid var(--bs-border-color); border-radius: .5rem; } .people label { display: flex; align-items: center; gap: .8rem; padding: .6rem .9rem; cursor: pointer; } .people label + label { border-top: 1px solid var(--bs-border-color); } .people input { flex: none; margin: 0; } .people span { flex: 1; min-width: 0; line-height: 1.3; } .people small { display: block; color: var(--t-dim); } .people em { font-style: normal; font-size: .85rem; color: var(--t-act); font-weight: 700; }
.acts .icon { margin-right: .35rem; } .reader { display: grid; gap: .6rem; padding: .9rem 0; border-top: 1px solid var(--bs-border-color); } .acts { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; } .wa { background: #0f7a45; border-color: #0f7a45; } @media (min-width: 768px) { .reader { grid-template-columns: 1fr auto; align-items: center; } .acts { display: flex; } }
</style>

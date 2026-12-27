<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { act, can, me, store } from '../store';
import { t, tr } from '../i18n';
import MeetingBar from '../components/MeetingBar.vue';
import Icon from '../components/Icon.vue';
import LangSwitch from '../components/LangSwitch.vue';
import ThemeSwitch from '../components/ThemeSwitch.vue';
import SalvationCard from '../components/SalvationCard.vue';
import HelpLine from '../components/HelpLine.vue';
import InstallApp from '../components/InstallApp.vue';
import PasswordForm from '../components/PasswordForm.vue';
const route = useRoute();
const menu = ref(false);
watch(() => route.fullPath, () => { menu.value = false; });
const ready = computed(() => me.value?.status === 'active' && !me.value.must_change_password);
const count = (rows, test) => rows?.filter(test).length ?? 0;
const mine = computed(() => [
    { to: 'home', label: t('Home', 'Nyumbani') }, { to: 'activities', label: t('Events calendar', 'Kalenda ya matukio'), short: t('Calendar', 'Kalenda') }, { to: 'my-contributions', label: t('My contributions', 'Michango yangu'), short: t('Giving', 'Michango') },
    { to: 'testimonies', label: t('Testimonies', 'Shuhuda'), n: can.value.testimonies ? count(store.state.testimonies, (x) => x.status === 'pending') : 0 }, { to: 'classes', label: t('Classes', 'Madarasa'), n: store.state.counts?.classes }, { to: 'bible', label: t('Bible reading', 'Kusoma Biblia'), n: store.state.counts?.bible }, { to: 'growth', label: t('Spiritual growth', 'Ukuaji wa kiroho'), n: store.state.counts?.growth }, can.value.analytics.length === 1 && { to: 'reports', label: t('My analytics', 'Takwimu zangu') }, { to: 'calling', label: t('My calling', 'Wito wangu') }, { to: 'library', label: t('Library', 'Maktaba') }, { to: 'prayer', label: t('Prayer requests', 'Maombi') }, { to: 'tasks', label: t('Tasks', 'Kazi'), n: store.state.counts?.tasks },
    (can.value.care || store.state.counts?.care) && { to: 'care', label: t('Member care', 'Ufuatiliaji'), n: store.state.counts?.care }, store.state.to_sign > 0 && { to: 'sign-reports', label: t('Reports to sign', 'Ripoti za kusaini'), n: store.state.to_sign }, store.state.shared_reports?.n && { to: 'shared-reports', label: t('Reports shared with me', 'Ripoti nilizoshirikishwa'), n: Number(store.state.shared_reports.fresh) }, { to: 'profile', label: t('My profile', 'Wasifu wangu') }].filter(Boolean));
const lead = computed(() => [
    can.value.admin && { to: 'overview', label: t('Overview', 'Muhtasari') },
    can.value.attendance && { to: 'attendance', label: t('Attendance', 'Mahudhurio'), n: store.state.counts?.attendance },
    can.value.members && { to: 'members', label: t('Members', 'Wanachama'), n: count(store.state.members, (u) => u.status === 'pending') },
    can.value.admin && { to: 'certificates', label: t('Certificates', 'Vyeti') },
    can.value.admin && { to: 'partners', label: t('Churches and organisations', 'Makanisa na taasisi'), n: store.state.counts?.partners },
    can.value.admin && { to: 'site', label: t('Website and policies', 'Tovuti na sera') },
    can.value.admin && { to: 'emails', label: t('Email notifications', 'Taarifa za barua pepe') },
    can.value.admin && { to: 'leadership', label: t('Leadership and permissions', 'Uongozi na ruhusa') },
    can.value.bible && { to: 'bible-report', label: t('Bible reading report', 'Ripoti ya kusoma Biblia') },
    can.value.admin && { to: 'growth-analysis', label: t('Growth analysis', 'Uchambuzi wa ukuaji') },
    can.value.giftings && { to: 'giftings', label: t('Members’ giftings', 'Vipawa vya wanachama') },
    (can.value.admin || can.value.department) && { to: 'departments', label: can.value.admin ? t('Departments', 'Idara') : t('My department', 'Idara yangu'), short: t('Department', 'Idara') },
    can.value.seeFinance && { to: 'finance', label: t('All contributions', 'Michango yote'), short: t('Finance', 'Fedha'), n: store.state.pending_contributions?.length },
    can.value.staff && { to: 'expenses', label: t('Expenses', 'Matumizi'), n: count(store.state.expenses, (e) => e.can_approve || e.can_pay) },
    can.value.staff && { to: 'projects', label: t('Projects', 'Miradi') },
    can.value.staff && { to: 'budget', label: t('Budget', 'Bajeti') },
    (can.value.staff || can.value.assets) && { to: 'assets', label: t('Property', 'Mali za KDTC') },
    can.value.department && (can.value.admin || me.value.department_id) && { to: 'department-report', label: can.value.admin ? t('Department reports', 'Ripoti za idara') : t('My department’s report', 'Ripoti ya idara yangu') },
    can.value.seeReport && { to: 'kdtc-report', label: t('KDTC report', 'Ripoti ya KDTC') },
    can.value.seeFinance && { to: 'statement', label: t('Financial reports', 'Ripoti za fedha') },
    can.value.analytics.length > 1 && { to: 'reports', label: t('Advanced analytics', 'Uchambuzi wa kina') },
    can.value.admin && { to: 'records', label: t('All records', 'Rekodi zote') },
    can.value.admin && { to: 'setup', label: t('System setup', 'Mipangilio ya mfumo') }].filter(Boolean));
const unread = computed(() => store.state.notices?.filter((n) => !n.read).length);
const all = computed(() => [...mine.value, ...lead.value]);
// The menu in groups. A group opens its own list; one that holds a single page for this person is shown as that page.
const GROUPS = computed(() => [
    { to: ['home'] },
    { key: 'faith', label: () => t('My spiritual growth', 'Ukuaji wangu'), to: ['bible', 'classes', 'growth', 'calling', 'library', ...(can.value.analytics?.length === 1 ? ['reports'] : [])] },
    { key: 'family', label: () => t('KDTC family', 'Familia ya KDTC'), to: ['activities', 'prayer', 'testimonies'] },
    { key: 'me', label: () => t('My account', 'Akaunti yangu'), to: ['my-contributions', 'tasks', 'sign-reports', 'shared-reports', 'profile'] },
    { lead: true, to: ['overview'] },
    { lead: true, key: 'people', label: () => t('People', 'Watu'), to: ['members', 'attendance', 'care', 'departments', 'leadership', 'certificates', 'partners'] },
    { lead: true, key: 'spirit', label: () => t('Spiritual progress', 'Maendeleo ya kiroho'), to: ['bible-report', 'growth-analysis', 'giftings'] },
    { lead: true, key: 'money', label: () => t('Money and property', 'Fedha na mali'), to: ['finance', 'expenses', 'projects', 'budget', 'assets'] },
    { lead: true, key: 'reports', label: () => t('Reports', 'Ripoti'), to: ['kdtc-report', 'department-report', 'statement', ...(can.value.analytics?.length > 1 ? ['reports'] : [])] },
    { lead: true, key: 'settings', label: () => t('Settings', 'Mipangilio'), to: ['setup', 'records', 'site', 'emails'] },
]);
const groups = computed(() => { const listed = GROUPS.value.flatMap((g) => g.to); const made = GROUPS.value.map((g) => ({ ...g, items: g.to.map((k) => all.value.find((i) => i.to === k)).filter(Boolean) })); made.at(-1).items.push(...all.value.filter((i) => !listed.includes(i.to))); return made.filter((g) => g.items.length).map((g) => ({ ...g, n: g.items.reduce((sum, i) => sum + (i.n || 0), 0) })); });
const firstLead = computed(() => groups.value.find((g) => g.lead));
const opened = ref(null);
// The group of the present page is open whenever the page changes.
watch(() => route.name, (name) => { opened.value = GROUPS.value.find((g) => g.to.includes(name))?.key ?? null; }, { immediate: true });
const quick = computed(() => ({ admin: ['overview', 'members', 'finance', 'expenses'], treasurer: ['home', 'finance', 'expenses', 'reports'], leader: ['home', can.value.attendance && 'attendance', 'activities', 'departments', 'expenses', 'classes'] }[me.value.role] ?? ['home', 'activities', 'my-contributions', 'testimonies']).map((k) => all.value.find((i) => i.to === k)).filter(Boolean).slice(0, 4));
</script>

<template>
    <div v-if="me" class="shell">
        <aside class="side" :class="{ open: menu }">
            <div class="d-flex align-items-center gap-2 mb-2 px-2"><img src="/logo.png" alt="" width="48" height="48"><b class="fs-4 flex-grow-1">KDTC</b><button class="btn btn-sm btn-gold d-lg-none" @click="menu = false">{{ t('Close', 'Funga') }}</button></div>
            <template v-if="ready">
                <template v-for="(g, i) in groups" :key="g.key ?? i"><small v-if="g === firstLead">{{ t('Leadership', 'Uongozi') }}</small>
                    <RouterLink v-if="g.items.length === 1" :to="{ name: g.items[0].to }" exact-active-class="on" active-class="">{{ g.items[0].label }}<i v-if="g.items[0].n">{{ g.items[0].n }}</i></RouterLink>
                    <template v-else><button class="group" :class="{ here: g.to.includes(route.name) }" :aria-expanded="opened === g.key" :aria-controls="`menu-${g.key}`" @click="opened = opened === g.key ? null : g.key"><span>{{ g.label() }}</span><i v-if="g.n && opened !== g.key">{{ g.n }}</i><svg viewBox="0 0 12 8" width="12" height="8" aria-hidden="true"><path d="M1 1.5l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" /></svg></button>
                        <div v-show="opened === g.key" :id="`menu-${g.key}`" class="sub"><RouterLink v-for="m in g.items" :key="m.to" :to="{ name: m.to }" exact-active-class="on" active-class="">{{ m.label }}<i v-if="m.n">{{ m.n }}</i></RouterLink></div></template></template>
            </template>
            <div class="d-flex align-items-center gap-2 px-2 pt-3"><Avatar :src="me.photo" :name="me.name" :size="42" /><small class="p-0">{{ me.name }}<br>{{ tr(me, 'title') || t('Member', 'Mwanachama') }}</small></div>
            <InstallApp v-slot="{ install }"><button @click="install">{{ t('Install the app', 'Weka app kwenye simu') }}</button></InstallApp>
            <RouterLink to="/" active-class="" exact-active-class="">{{ t('Public page', 'Ukurasa wa umma') }}</RouterLink>
            <button @click="act('POST', 'logout')">{{ t('Log out', 'Toka') }}</button>
        </aside>
        <div class="work">
            <header class="bar sticky-top"><button type="button" class="top-btn d-lg-none" :aria-label="t('Menu', 'Menyu')" @click="menu = true"><Icon name="menu" :size="26" /></button><b class="where">{{ all.find((i) => i.to === route.name)?.label ?? { 'sign-reports': t('Reports to sign', 'Ripoti za kusaini'), 'shared-reports': t('Reports shared with me', 'Ripoti nilizoshirikishwa') }[route.name] ?? t('Notices', 'Taarifa') }}</b><RouterLink v-if="ready" :to="{ name: 'notices' }" class="top-btn" :aria-label="t(`Notices, ${unread} new`, `Taarifa, ${unread} mpya`)" :title="t('Notices', 'Taarifa')"><Icon name="bell" :size="21" /><i v-if="unread">{{ unread }}</i></RouterLink><ThemeSwitch /><LangSwitch /></header>
            <main class="p-3 p-lg-4">
                <div v-if="me.status === 'pending'" class="card"><div class="card-body"><h1 class="h2">{{ t('Your request was received', 'Ombi lako limepokelewa') }}</h1><p class="mb-0">{{ t('An administrator will approve your membership. After that, activities, contributions and testimonies open here.', 'Msimamizi ataidhinisha uanachama wako. Kisha shughuli, michango na shuhuda zitafunguka hapa.') }}</p><HelpLine topic="join" class="mt-3" :words="t('Shalom, I registered and am waiting for approval.', 'Shalom, nimejisajili KDTC na nasubiri kuidhinishwa.')" /></div></div><SalvationCard v-if="me.status === 'pending' && me.about?.saved === 'no'" class="mt-3" />
                <div v-else-if="me.must_change_password" class="card" style="max-width: 560px"><div class="card-body"><h1 class="h2">{{ t('Choose your own password', 'Chagua nenosiri lako') }}</h1><PasswordForm /></div></div>
                <template v-else><MeetingBar /><RouterView /></template>
            </main>
        </div>
        <nav v-if="ready" class="tabs d-lg-none"><RouterLink v-for="i in quick" :key="i.to" :to="{ name: i.to }" exact-active-class="on" active-class="">{{ i.short ?? i.label }}<i v-if="i.n">{{ i.n }}</i></RouterLink></nav>
    </div>
</template>

<style scoped>
.shell { min-height: 100vh; } .work { min-width: 0; } main { max-width: 1180px; padding-bottom: 96px !important; }
.side { display: none; flex-direction: column; gap: 2px; padding: 1rem .75rem; background: var(--k-teal); color: var(--k-cream); } .side.open { display: flex; position: fixed; inset: 0; z-index: 1040; overflow: auto; }
.side small { padding: .85rem .65rem .25rem; color: #A9C6C1; } .side > a, .side > button, .sub a { display: flex; justify-content: space-between; align-items: center; min-height: 44px; padding: .4rem .65rem; border: 0; border-radius: .5rem; background: none; color: inherit; font-weight: 700; text-decoration: none; text-align: left; } .side > a:hover, .side > button:hover, .sub a:hover { background: #28505c; } .side .on, .side .on:hover { background: var(--k-gold); color: var(--k-ink); }
.group { gap: .6rem; } .side .group span { flex: 1; } .group svg { transition: transform .15s; opacity: .8; } .group[aria-expanded='true'] svg { transform: rotate(180deg); } .group.here { box-shadow: inset 3px 0 0 var(--k-gold); } .sub { display: grid; gap: 2px; margin: 0 0 .35rem .75rem; padding-left: .5rem; border-left: 1px solid #4d727a; } .sub a { font-weight: 500; }
.side i, .tabs i { font-style: normal; background: var(--k-gold); color: var(--k-ink); border-radius: 12px; padding: 0 8px; font-size: .85rem; } .side .on i { background: var(--k-deep); color: #fff; }
.where { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; } .bar { display: flex; align-items: center; gap: .6rem; padding: .5rem 1rem; background: var(--k-teal); color: var(--k-cream); font-size: 1.15rem; }
.tabs { position: fixed; inset: auto 0 0; z-index: 1030; display: flex; background: var(--c-card); border-top: 1px solid var(--bs-border-color); } .tabs a { flex: 1; min-width: 0; min-height: 58px; display: flex; gap: 4px; align-items: center; justify-content: center; border-top: 4px solid transparent; color: var(--t-dim); font-size: .9rem; font-weight: 700; text-decoration: none; text-align: center; } .tabs .on { color: var(--t-deep); border-color: var(--k-gold); }
@media (min-width: 992px) { .shell { display: grid; grid-template-columns: 250px minmax(0, 1fr); } .side, .side.open { display: flex; position: sticky; inset: 0 auto auto auto; height: 100vh; overflow: auto; } }
@media print { .side, .bar, .tabs { display: none !important; } .shell { display: block; min-height: 0; } main { padding: 0 !important; } }
</style>

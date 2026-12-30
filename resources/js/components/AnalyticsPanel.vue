<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { api, can, usePage } from '../store';
import { custom } from '../dates';
import { date, locale, t, today } from '../i18n';
import { printAs } from '../period';
import FilePreview from './FilePreview.vue';
import LogoPages from './LogoPages.vue';
import SignBox from './SignBox.vue';
import Signatures from './Signatures.vue';
import AnalyticsSection from './AnalyticsSection.vue';
/** Advanced analytics: a page of its own (Reports.vue), and inside the admin's overview, where one's own figures are left out. App\Services\Analytics gives one section at a time, always with the same length of time before it. */
const props = defineProps({ inside: Boolean });
const keys = computed(() => can.value.analytics.filter((k) => !props.inside || k !== 'mine'));
// To begin with, the last six months.
const sixth = () => { const [y, m] = today().split('-').map(Number); return new Date(Date.UTC(y, m - 6, 1)).toISOString().slice(0, 10); };
const dates = ref(custom(sixth(), today())); const from = computed(() => dates.value.from); const to = computed(() => dates.value.to); const tab = ref(props.inside && keys.value.includes('overview') ? 'overview' : keys.value[0]);
const page = usePage(() => `analytics/${tab.value}?from=${from.value}&to=${to.value}`, null);
let wait; watch([tab, from, to], ([k], [was]) => { if (k !== was) page.data = null; clearTimeout(wait); wait = setTimeout(page.reload, k !== was ? 0 : 300); });
const TABS = computed(() => [['mine', can.value.analytics.length > 1 ? t('My own', 'Zangu binafsi') : t('My analytics', 'Takwimu zangu')], ['team', t('My team', 'Timu yangu')], ['overview', t('Overview', 'Picha kamili')], ['members', t('Members', 'Wanachama')], ['engagement', t('Engagement', 'Ushiriki')], ['discipleship', t('Discipleship', 'Uanafunzi')], ['finance', t('Finance', 'Fedha')], ['departments', t('Departments', 'Idara')], ['partners', t('Partners', 'Washirika')], ['community', t('Care and testimonies', 'Huduma na shuhuda')], ['salvation', t('Salvation', 'Wokovu')], ['together', t('Mentors, groups, serving', 'Ulezi, vikundi, zamu')]].filter(([k]) => keys.value.includes(k)).sort((a, b) => keys.value.indexOf(a[0]) - keys.value.indexOf(b[0])));
const d = computed(() => page.data);
// Downloading: all sections or some, as PDF (the browser's own print window), Word or Excel.
const saving = ref(false); const chosen = ref([]); const busy = ref(false); const problem = ref(''); const every = ref(null);
const people = ref([]);
const start = () => { people.value = []; const shared = TABS.value.map((x) => x[0]).filter((k) => k !== 'mine'); chosen.value = shared.length ? shared : ['mine']; problem.value = ''; saving.value = true; };
const file = (kind) => `/export/analytics.${kind}?from=${from.value}&to=${to.value}&sections=${chosen.value.join(',')}&lang=${locale.lang}`;
const pdf = async () => {
    busy.value = true; problem.value = '';
    try {
        const picked = TABS.value.filter((x) => chosen.value.includes(x[0]));
        const got = await Promise.all(picked.map(([k]) => api('GET', `analytics/${k}?from=${from.value}&to=${to.value}`)));
        every.value = picked.map(([key, title], i) => ({ key, title, data: got[i] })); saving.value = false;
        await nextTick(); await new Promise((done) => { setTimeout(done, 700); });   // the charts take their width, the window closes
        printAs(`KDTC ${t('analytics', 'uchambuzi')} ${from.value} ${to.value}`);
    } catch (e) { problem.value = e.message; } finally { busy.value = false; }
};
// Phones may still be reading the page after print() returns, so it stays until something else is chosen.
watch([tab, from, to], () => { every.value = null; });
</script>

<template>
    <div class="d-grid gap-4" :class="{ all: every }">
        <div class="d-flex flex-wrap justify-content-between gap-2"><div><component :is="inside ? 'h2' : 'h1'" class="mb-1">{{ TABS.length > 1 ? t('Advanced analytics', 'Uchambuzi wa kina') : t('My analytics', 'Takwimu zangu') }}</component><p v-if="d" class="mb-0 text-secondary">{{ date(d.from) }} – {{ date(d.to) }}. {{ t('Compared with ', 'Inalinganishwa na ') }}{{ date(d.before[0]) }} – {{ date(d.before[1]) }}.</p></div><div class="d-print-none align-self-start"><button class="btn btn-primary" @click="start">{{ t('Download', 'Pakua') }}</button></div></div>
        <div class="d-print-none d-grid gap-3"><DateRange v-model="dates" bare past />
            <div v-if="TABS.length > 1" class="tabs" role="tablist"><button v-for="[k, name] in TABS" :key="k" role="tab" :aria-selected="tab === k" :class="{ on: tab === k }" @click="tab = k">{{ name }}</button></div></div>
        <h2 class="d-none d-print-block mb-0">{{ TABS.find((x) => x[0] === tab)[1] }}</h2>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p><p v-else-if="!d" class="text-secondary mb-0">{{ t('Working out the figures…', 'Inahesabu takwimu…') }}</p>

        <AnalyticsSection v-if="d" class="d-one" :data="d" />
        <!-- For "all in one PDF": measured at the width of the paper, seen only on it. -->
        <div v-if="every" class="paper" aria-hidden="true"><LogoPages><h1>{{ t('Analytical report', 'Ripoti ya uchambuzi') }}</h1><p>{{ date(every[0].data.from) }} – {{ date(every[0].data.to) }}</p><section v-for="x in every" :key="x.key"><h2>{{ x.title }}</h2><AnalyticsSection :data="x.data" /></section><Signatures v-if="people.length" :people="people" /></LogoPages></div>

        <AppModal v-if="saving" :title="t('Download the analytics', 'Pakua uchambuzi')" @close="saving = false"><div class="d-grid gap-4"><fieldset v-if="TABS.length > 1"><legend class="form-label fs-6">{{ t('What to include', 'Nini kiwepo') }}</legend><div class="d-flex flex-wrap gap-2 mb-2"><button type="button" class="btn btn-sm" :class="chosen.length === TABS.length ? 'btn-dark' : 'btn-outline-primary'" @click="chosen = TABS.map((x) => x[0])">{{ t('All sections', 'Sehemu zote') }}</button><button type="button" class="btn btn-sm" :class="chosen.length === 1 && chosen[0] === tab ? 'btn-dark' : 'btn-outline-primary'" @click="chosen = [tab]">{{ t('Only this one', 'Hii tu') }}</button></div><div v-for="[k, name] in TABS" :key="k" class="form-check"><input :id="'an-' + k" v-model="chosen" type="checkbox" class="form-check-input" :value="k"><label class="form-check-label" :for="'an-' + k">{{ name }}</label></div></fieldset>
            <p class="mb-0 text-secondary">{{ date(from) }} – {{ date(to) }}. {{ t('PDF has the charts. Excel is for working with the figures.', 'PDF ina chati. Excel ni ya kufanyia kazi takwimu.') }}</p><p v-if="problem" class="text-danger mb-0">{{ problem }}</p>
            <p v-if="chosen.length > 1 && chosen.includes('mine')" class="mb-0">{{ t('To sign, untick “My own”. A signed report has only the figures of KDTC.', 'Ili kusaini, ondoa tiki kwenye “Zangu binafsi”. Ripoti yenye saini ina takwimu za KDTC tu.') }}</p>
            <SignBox v-if="chosen.length && !chosen.includes('mine')" v-model="people" kind="analytics" :query="`from=${from}&to=${to}&sections=${[...chosen].sort().join(',')}`" />
            <div class="d-grid gap-2"><FilePreview :href="file('docx')" :title="t('Analytical report', 'Ripoti ya uchambuzi')" :disabled="!chosen.length" /><button type="button" class="btn btn-outline-primary" :disabled="!chosen.length || busy" @click="pdf">{{ busy ? t('Preparing…', 'Inaandaa…') : t('PDF, with charts', 'PDF, yenye chati') }}</button><a class="btn btn-outline-primary" :class="{ disabled: !chosen.length }" :href="file('docx')">{{ t('Word document', 'Hati ya Word') }}</a><a class="btn btn-outline-primary" :class="{ disabled: !chosen.length }" :href="file('xlsx')">Excel</a></div></div></AppModal>
    </div>
</template>

<style scoped>
.tabs { display: flex; gap: .2rem; overflow-x: auto; border-bottom: 2px solid var(--bs-border-color); scrollbar-width: none; } .tabs button { flex: none; min-height: 46px; padding: .4rem .9rem; border: 0; border-bottom: 4px solid transparent; margin-bottom: -2px; background: none; font-weight: 700; color: var(--t-dim); } .tabs .on { color: var(--t-deep); border-color: var(--k-gold); }
.paper { position: absolute; left: -10000px; top: 0; width: 680px; visibility: hidden; }
@media print { .all > *:not(.paper) { display: none !important; } .paper { position: static; visibility: visible; } .paper section + section { break-before: page; } .paper h1 { text-align: center; margin: 0; } .paper h1 + p { text-align: center; } .paper h2 { margin: 0 0 1rem; } }
</style>

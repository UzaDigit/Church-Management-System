<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { can, request } from '../store';
import { NOW, opened, UNTIL } from '../source';
import { date, money, t } from '../i18n';
import Icon from './Icon.vue';
/** The records behind a figure that was pressed. A line may open more: who came on that day, or the member. */
const router = useRouter(); const now = computed(() => opened.value.at(-1)); const data = ref(null); const problem = ref(''); let turn = 0;
const load = async (s) => { data.value = null; problem.value = ''; if (!s) return; const mine = ++turn; const q = new URLSearchParams({ from: s.from, to: s.to }); Object.entries(s.by).forEach(([k, v]) => q.append(`by[${k}]`, v ?? '')); try { const r = await request('GET', `source/${s.kind}?${q}`); if (mine === turn) data.value = r; } catch (e) { if (mine === turn) problem.value = e.message; } };
watch(now, load); const close = () => { opened.value = []; }; onBeforeUnmount(close); const route = useRoute(); watch(() => route.fullPath, close);
const when = computed(() => { const s = now.value; return NOW.includes(s.kind) || (s.kind === 'tasks' && ['open', 'late'].includes(s.by.is)) || (s.kind === 'library' && !s.by.added) || s.by.all ? '' : UNTIL.includes(s.kind) ? t('up to ', 'hadi ') + date(s.to) : s.from === s.to ? date(s.from) : `${date(s.from)} – ${date(s.to)}`; });
const figure = computed(() => { const d = data.value; const n = d.figure.toLocaleString('en-US'); return d.unit === 'money' ? money(d.figure) : d.unit === 'percent' ? `${n}%` : n; });
const PAGES = { mentors: () => t('Mentors and disciples', 'Walezi na wanafunzi'), 'home-groups': () => t('Home groups', 'Vikundi vya nyumbani'), roster: () => t('Serving roster', 'Zamu za kuhudumu'), members: () => t('Members', 'Wanachama'), attendance: () => t('Attendance', 'Mahudhurio'), 'bible-report': () => t('Bible reading report', 'Ripoti ya usomaji wa Biblia'), finance: () => t('Finance', 'Fedha'), statement: () => t('Financial report', 'Ripoti ya fedha'), expenses: () => t('Expenses', 'Matumizi'), tasks: () => t('Tasks', 'Kazi'), activities: () => t('Events calendar', 'Kalenda ya matukio'), departments: () => t('Departments', 'Idara'), partners: () => t('Partners', 'Washirika'), testimonies: () => t('Testimonies', 'Shuhuda'), prayer: () => t('Prayer', 'Maombi'), care: () => t('Member care', 'Ufuatiliaji'), library: () => t('Library', 'Maktaba'), classes: () => t('Classes', 'Madarasa'), certificates: () => t('Certificates', 'Vyeti'), bible: () => t('Bible reading', 'Kusoma Biblia'), 'my-contributions': () => t('My contributions', 'Michango yangu') };
const page = computed(() => { const p = data.value?.page; if (!p) return null; const to = router.resolve({ name: p }); return (to.meta.needs && !can.value[to.meta.needs]) || (p === 'care' && !can.value.care) ? null : { to, label: PAGES[p]?.() ?? '' }; });
const go = (r) => { if (r.next) opened.value = [...opened.value, { kind: r.next[0], by: r.next[1], from: r.day ?? now.value.from, to: r.day ?? now.value.to, title: `${r.title}, ${date(r.day)}` }]; else router.push({ name: 'members', query: { view: r.member } }); };
const opens = (r) => (r.next ? can.value.sources.includes(r.next[0]) : r.member && can.value.members);
</script>

<template>
    <AppModal v-if="now" :title="now.title" @close="close"><div class="d-grid gap-3 source" :data-figure="data?.figure">
        <button v-if="opened.length > 1" type="button" class="btn btn-sm btn-outline-primary justify-self-start" @click="opened = opened.slice(0, -1)"><Icon name="back" class="me-2" />{{ t('Back', 'Rudi') }}</button>
        <p v-if="problem" class="text-danger mb-0">{{ problem }}</p><p v-else-if="!data" class="text-secondary mb-0" role="status">{{ t('Loading…', 'Inapakia…') }}</p>
        <template v-else><div class="sum"><b class="num">{{ now.mean ?? figure }}</b><span>{{ when }}</span></div><p v-if="now.mean !== undefined" class="mb-0">{{ ['requests', 'care'].includes(now.kind) ? t(`Days on average, from these ${data.count} records.`, `Wastani wa siku, kutokana na kumbukumbu hizi ${data.count}.`) : t(`Average, from a total of ${figure} in ${data.unit === 'sum' ? data.rows.filter((r) => r.value).length : data.count} records.`, `Wastani, kutokana na jumla ya ${figure} kwenye kumbukumbu ${data.unit === 'sum' ? data.rows.filter((r) => r.value).length : data.count}.`) }}</p>
            <p v-if="data.hidden" class="mb-0">{{ t('Names are only for those who were given this work. You can see how many there are.', 'Majina yanaonekana kwa waliopewa kazi hii tu. Wewe unaweza kuona idadi.') }}</p>
            <p v-else-if="!data.rows.length" class="mb-0">{{ t('There are no records behind this figure yet.', 'Bado hakuna kumbukumbu nyuma ya takwimu hii.') }}</p>
            <ul v-else><li v-for="(r, i) in data.rows" :key="i"><component :is="opens(r) ? 'button' : 'div'" :type="opens(r) ? 'button' : null" class="rec" @click="opens(r) && go(r)"><span class="what"><b>{{ r.title }}</b><small>{{ [r.day && date(r.day), r.sub].filter(Boolean).join(' · ') }}</small></span><span v-if="r.value !== null" class="num val">{{ data.unit === 'money' || r.money ? money(r.value) : r.value.toLocaleString('en-US') }}</span><i v-if="opens(r)" aria-hidden="true">›</i></component></li></ul>
            <p v-if="!data.hidden && data.count > data.rows.length" class="small text-secondary mb-0">{{ t(`The first ${data.rows.length} of ${data.count} are shown.`, `Zinaonyeshwa ${data.rows.length} za kwanza kati ya ${data.count}.`) }}</p>
            <RouterLink v-if="page" class="btn btn-primary" :to="page.to">{{ t('Open: ', 'Fungua: ') + page.label }}</RouterLink></template></div></AppModal>
</template>

<style scoped>
.source { grid-template-columns: minmax(0, 1fr); } .justify-self-start { justify-self: start; } .sum { display: flex; flex-wrap: wrap; align-items: baseline; gap: .2rem 1rem; } .sum b { font-size: 1.5rem; font-weight: 900; line-height: 1.1; } .sum span { color: var(--t-dim); } ul { list-style: none; margin: 0; padding: 0; }
.rec { display: flex; align-items: center; gap: .8rem; width: 100%; min-height: 52px; padding: .5rem .2rem; border: 0; border-top: 1px solid var(--bs-border-color); background: none; color: inherit; text-align: left; } button.rec:hover { background: var(--c-soft); } .what { flex: 1; min-width: 0; display: grid; line-height: 1.3; overflow-wrap: anywhere; } .what small { color: var(--t-dim); } .val { font-weight: 800; white-space: nowrap; } i { font-style: normal; font-size: 1.3rem; color: var(--t-act); }
</style>

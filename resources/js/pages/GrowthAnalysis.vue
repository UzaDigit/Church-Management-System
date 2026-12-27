<script setup>
import { computed, ref } from 'vue';
import { act, department, store, useForm, usePage } from '../store';
import HowScored from '../components/HowScored.vue';
import { STEPS, rule } from '../labels';
import { date, t, tr } from '../i18n';
import { lang, LEVEL_COLORS, LEVELS, level, ranked } from '../growth';
const page = usePage('growth/analysis', { areas: [], advice: {}, people: [], groups: [], area_results: [], private: [], missing: [], overall: null, due: 0, members: 0 });
const tab = ref('group'); const who = ref(null); const only = ref(true); const q = ref(''); const asking = ref(false);
const form = useForm({ user_id: null, reason: 'encourage', note: '', assigned_to: null });
const d = computed(() => page.data); const area = (k) => tr(d.value.areas.find((a) => a.key === k));
const tabs = computed(() => [['group', t('Whole group', 'Kundi zima')], ['people', t('Person by person', 'Mtu mmoja mmoja')], ['parts', t('Departments and classes', 'Idara na madarasa')]]);
const waiting = computed(() => d.value.people.filter((p) => p.attention));
const weakest = computed(() => d.value.area_results.filter((a) => level(a.average) !== 'strong').slice(0, 3));
const people = computed(() => d.value.people.filter((p) => (!only.value || p.attention) && p.name.toLowerCase().includes(q.value.toLowerCase())));
const help = (p) => ranked(p.areas, d.value.areas).filter((r) => level(r.value) !== 'strong').slice(0, 3);
const statements = (p) => d.value.areas.flatMap((a) => a.items).filter((i) => p.low_items.includes(i.key));
const why = (p) => [p.overall < rule('growth_low') && t('low overall', 'iko chini kwa ujumla'), Math.min(...Object.values(p.areas).filter(Boolean)) <= rule('growth_area') && t('very low in one area', 'chini sana kwenye eneo moja'), p.change !== null && p.change <= -rule('growth_drop') && t('dropped since last time', 'imeshuka tangu mara iliyopita')].filter(Boolean).join(', ');
const signed = (n) => (n > 0 ? `+${n}` : String(n));
const follow = (p) => { form.reset({ user_id: p.id, reason: 'encourage', note: t('Please call or visit to encourage and pray with them.', 'Tafadhali mpigie simu au mtembelee, umtie moyo na kuomba naye.'), assigned_to: null }); asking.value = true; };
const send = async () => { if (await form.send('POST', 'care')) { asking.value = false; who.value = null; page.reload(); } };
const remind = async () => { if (await act('POST', 'growth/remind')) page.reload(); };
</script>

<template>
    <div class="d-grid gap-4">
        <div><h1>{{ t('Growth analysis', 'Uchambuzi wa ukuaji') }}</h1><p class="mb-0">{{ t('From the members’ own answers, to know who to walk with and how. It is not a ranking of people.', 'Inatokana na majibu ya wanachama wenyewe, ili ujue nani wa kutembea naye na kwa namna gani. Si orodha ya kushindanisha watu.') }}</p></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.ready">
            <div class="kpis"><div><b>{{ d.people.length }} / {{ d.members }}</b><span>{{ t('Members who shared results', 'Walioshirikisha matokeo') }}</span></div><div><b>{{ d.overall ?? '–' }}</b><span>{{ t('Average, out of 5', 'Wastani, kati ya 5') }}</span></div><div><b>{{ waiting.length }}</b><span>{{ t('Need attention', 'Wanahitaji msaada') }}</span></div><div><b>{{ d.missing.length }}</b><span>{{ t('Have not answered', 'Hawajajitathmini') }}</span></div></div>
            <HowScored kind="growth" office />
            <div class="d-flex flex-wrap gap-2"><button v-for="[k, l] in tabs" :key="k" class="btn" :class="tab === k ? 'btn-dark' : 'btn-outline-primary'" :aria-pressed="tab === k" @click="tab = k">{{ l }}</button></div>
            <div v-if="!d.people.length" class="card"><div class="card-body">{{ t('No member has shared results yet. Each member chooses this when taking the self-check. Checks taken before this change stay private until the member allows it on the Spiritual growth page.', 'Bado hakuna mwanachama aliyeshirikisha matokeo. Kila mwanachama anachagua hili anapojitathmini. Tathmini za kabla ya mabadiliko haya zinabaki faragha hadi mwanachama aruhusu kwenye ukurasa wa Ukuaji wa kiroho.') }}</div></div>

            <template v-if="tab === 'group' && d.people.length">
                <div class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Each area, lowest first', 'Kila eneo, la chini kwanza') }}</h2>
                    <div class="d-flex flex-wrap gap-3 small mb-3"><span v-for="(l, k) in LEVELS" :key="k" class="key"><i :style="{ background: LEVEL_COLORS[k] }"></i>{{ l[1]() }}</span></div>
                    <div v-for="a in d.area_results" :key="a.key" class="mb-3"><div class="d-flex justify-content-between gap-2"><span>{{ area(a.key) }}</span><b class="num">{{ a.average }} / 5</b></div><div class="split"><template v-for="k in ['low', 'mid', 'strong']" :key="k"><i v-if="a[k]" :style="{ flexGrow: a[k], background: LEVEL_COLORS[k] }"></i></template></div><div class="small text-secondary">{{ ['low', 'mid', 'strong'].filter((k) => a[k]).map((k) => `${LEVELS[k][1]()}: ${a[k]}`).join(' · ') }}</div></div></div></div>
                <div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('What KDTC can do for the whole group', 'KDTC ifanye nini kwa kundi zima') }}</h2><div v-for="a in weakest" :key="a.key" class="list-row"><div><b>{{ area(a.key) }}</b> <span class="badge" :class="LEVELS[level(a.average)][0]">{{ a.average }}</span><div>{{ lang(d.advice[a.key].group) }}</div><div class="small text-secondary">{{ lang(d.advice[a.key].verse) }}</div></div></div><p v-if="!weakest.length" class="mb-0">{{ t('Every area averages 4 or more. Ask strong members to help others grow.', 'Kila eneo lina wastani wa 4 au zaidi. Waombe walio imara wawasaidie wengine kukua.') }}</p></div></div>
            </template>

            <template v-if="tab === 'people' && d.people.length">
                <div class="d-flex flex-wrap gap-2"><button class="btn btn-sm" :class="only ? 'btn-dark' : 'btn-outline-primary'" @click="only = true">{{ t('Need attention', 'Wanahitaji msaada') }} ({{ waiting.length }})</button><button class="btn btn-sm" :class="only ? 'btn-outline-primary' : 'btn-dark'" @click="only = false">{{ t('Everyone', 'Wote') }} ({{ d.people.length }})</button></div>
                <input v-model="q" type="search" class="form-control" :aria-label="t('Search by name', 'Tafuta kwa jina')" :placeholder="t('Search by name', 'Tafuta kwa jina')">
                <div class="card"><div class="card-body"><div v-for="p in people" :key="p.id" class="list-row"><div><b>{{ p.name }}</b> <span class="badge" :class="LEVELS[level(p.overall)][0]">{{ p.overall }} / 5</span> <span v-if="p.followed" class="badge b-plain">{{ t('Being followed up', 'Anafuatiliwa') }}</span><div class="small text-secondary">{{ date(p.taken_on) }}<template v-if="p.department_id"> · {{ tr(department(p.department_id)) }}</template><template v-if="p.change"> · {{ signed(p.change) }} {{ t('since last time', 'tangu mara iliyopita') }}</template></div><div v-if="help(p).length" class="small"><b>{{ t('Help with:', 'Msaidie kwenye:') }}</b> {{ help(p).map((r) => `${r.name} (${r.value})`).join(', ') }}</div></div><button class="btn btn-sm btn-primary" @click="who = p">{{ t('See analysis', 'Ona uchambuzi') }}</button></div><p v-if="!people.length" class="text-secondary mb-0">{{ t('Nobody here.', 'Hakuna mtu hapa.') }}</p></div></div>
            </template>

            <div v-if="tab === 'parts' && d.people.length" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Departments and classes, lowest first', 'Idara na madarasa, la chini kwanza') }}</h2><p class="small text-secondary">{{ t('With few answers, look at the people rather than the average.', 'Majibu yakiwa machache, angalia watu badala ya wastani.') }}</p><div v-for="(g, i) in d.groups" :key="i" class="list-row"><div><b>{{ tr(g) }}</b> <span class="badge b-plain">{{ g.kind === 'class' ? t('Class', 'Darasa') : t('Department', 'Idara') }}</span><div class="small text-secondary">{{ t(`${g.answered} of ${g.members} shared`, `${g.answered} kati ya ${g.members} wameshirikisha`) }}<template v-if="g.attention"> · {{ g.attention }} {{ t('need attention', 'wanahitaji msaada') }}</template></div><div v-if="g.answered" class="small"><b>{{ t('Lowest:', 'Ya chini:') }}</b> {{ g.lowest.map(area).join(', ') }}</div></div><b class="num">{{ g.average === null ? '–' : `${g.average} / 5` }}</b></div></div></div>

            <div class="card"><div class="card-body"><h2 class="card-title mb-2">{{ t('Not in this analysis', 'Wasio kwenye uchambuzi huu') }}</h2><p v-if="d.missing.length" class="mb-2"><b>{{ t('Have not answered:', 'Hawajajitathmini:') }}</b> {{ d.missing.join(', ') }}</p><p v-if="d.private.length" class="mb-2"><b>{{ t('Answered and kept it private:', 'Wamejitathmini na kuweka faragha:') }}</b> {{ d.private.join(', ') }}</p><p v-if="!d.missing.length && !d.private.length" class="mb-0">{{ t('Everyone is included.', 'Kila mtu amejumuishwa.') }}</p><button v-if="d.due" class="btn btn-sm btn-outline-primary" :disabled="store.busy" @click="remind">{{ t('Remind those who are due', 'Wakumbushe wanaotakiwa kujitathmini') }} ({{ d.due }})</button></div></div>
        </template>

        <AppModal v-if="who && !asking" :title="who.name" @close="asking || (who = null)"><div class="d-grid gap-4">
            <div><span class="badge" :class="LEVELS[level(who.overall)][0]">{{ who.overall }} / 5 · {{ LEVELS[level(who.overall)][1]() }}</span> <span class="small text-secondary">{{ date(who.taken_on) }}</span><p v-if="who.attention" class="mb-0 mt-2"><b>{{ t('Why now:', 'Kwa nini sasa:') }}</b> {{ why(who) }}</p><p v-if="who.history.length > 1" class="mb-0 small">{{ who.history.map((h) => `${date(h.taken_on)}: ${h.overall}`).join(' → ') }}</p></div>
            <div><h3 class="h5">{{ t('Results', 'Matokeo') }}</h3><div v-for="r in ranked(who.areas, d.areas)" :key="r.key" class="mb-2"><div class="d-flex justify-content-between"><span>{{ r.name }}</span><span><b class="num">{{ r.value }}</b><span v-if="who.before" class="small text-secondary"> ({{ signed(Math.round((r.value - who.before[r.key]) * 10) / 10) }})</span></span></div><div class="track"><i :style="{ width: (r.value / 5) * 100 + '%', background: LEVEL_COLORS[level(r.value)] }"></i></div></div></div>
            <div v-if="statements(who).length"><h3 class="h5">{{ t('Answered never or rarely', 'Alijibu kamwe au mara chache') }}</h3><ul class="mb-0"><li v-for="s in statements(who)" :key="s.key">{{ tr(s, 'text') }}</li></ul></div>
            <div><h3 class="h5">{{ t('How to help', 'Namna ya kumsaidia') }}</h3><div v-for="r in help(who)" :key="r.key" class="mb-3"><b>{{ r.name }}</b><ul class="mb-0"><li v-for="x in lang(d.advice[r.key].leader)" :key="x">{{ x }}</li></ul><span class="small text-secondary">{{ lang(d.advice[r.key].verse) }}</span></div><p v-if="!help(who).length" class="mb-0">{{ t('Strong in every area. Ask this person to help someone else grow.', 'Yuko imara kwenye kila eneo. Mwombe amsaidie mtu mwingine kukua.') }}</p></div>
            <div><h3 class="h5">{{ t('Steps on the journey', 'Hatua za safari') }}</h3><div v-for="(l, k) in STEPS" :key="k" class="d-flex justify-content-between gap-2 py-1"><span>{{ l() }}</span><span class="badge align-self-center" :class="who.steps[k] ? 'b-ok' : 'b-plain'">{{ who.steps[k] ? t('Yes', 'Ndiyo') : t('Not yet', 'Bado') }}</span></div></div>
            <p v-if="who.next_step" class="words mb-0"><b>{{ t('Their own next step:', 'Hatua aliyoichagua mwenyewe:') }}</b> {{ who.next_step }}</p>
            <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" @click="follow(who)">{{ t('Ask someone to follow up', 'Weka mtu wa kumfuatilia') }}</button><a class="btn btn-outline-primary" :href="'tel:' + who.phone">{{ t('Call', 'Piga simu') }}</a></div>
            <p class="small text-secondary mb-0">{{ t('Shared in trust. Speak with them privately, listen first, and do not show these results to others.', 'Amekushirikisha kwa kukuamini. Zungumza naye faraghani, msikilize kwanza, na usiwaonyeshe wengine matokeo haya.') }}</p>
        </div></AppModal>
        <AppModal v-if="asking" :title="t('Follow up: ', 'Mfuatilie: ') + who.name" @close="asking = false"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="assigned_to" :form="form" :label="t('Who will follow up?', 'Nani atafuatilia?')" :empty="t('Not chosen', 'Hajachaguliwa')" :options="store.state.people.filter((p) => p.id !== who.id).map((p) => ({ value: p.id, label: p.name }))" /><FormField name="note" type="textarea" :form="form" :label="t('Note', 'Maelezo')" :hint="t('The helper sees this note, not the results.', 'Atakayefuatilia anaona maelezo haya, si matokeo.')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>
</template>

<style scoped>
.split { display: flex; gap: 2px; height: 14px; } .split i { flex-basis: 0; } .split i:last-child { border-radius: 0 4px 4px 0; } .key { display: inline-flex; align-items: center; gap: .4rem; } .key i { width: 12px; height: 12px; border-radius: 2px; }
.track { height: 10px; border-radius: 0 4px 4px 0; background: var(--c-track); } .track i { display: block; height: 100%; border-radius: 0 4px 4px 0; } ul { padding-left: 1.2rem; }
</style>

<script setup>
import { computed, ref } from 'vue';
import { act, ask, can, useForm, usePage } from '../store';
import { date, t, tr } from '../i18n';
import { IN } from '../charts';
import { STEPS, rule } from '../labels';
import GrowthSummary from '../components/GrowthSummary.vue';
const page = usePage('growth', { areas: [], advice: {}, mine: [], shared: [], steps: {}, overview: null });
const open = ref(false);
const blank = () => ({ answers: {}, next_step: '', shared: false, for_leaders: null });
const form = useForm(blank()); const finished = ref(false);
const scale = computed(() => [t('Never', 'Kamwe'), t('Rarely', 'Mara chache'), t('Sometimes', 'Wakati mwingine'), t('Often', 'Mara nyingi'), t('Always', 'Daima')]);
const total = computed(() => page.data.areas.reduce((s, a) => s + a.items.length, 0));
const send = async () => { if (Object.keys(form.data.answers).length < total.value) { form.problem = t('Please answer every statement.', 'Tafadhali jibu kila sentensi.'); return; } if (form.data.for_leaders === null) { form.problem = t('Choose who may see your results.', 'Chagua nani aone matokeo yako.'); return; } if (await form.send('POST', 'growth')) { open.value = false; await page.reload(); finished.value = true; } };
const mine = computed(() => page.data.mine); const last = computed(() => mine.value.at(-1)); const first = computed(() => mine.value[0]);
const rows = (now, then) => page.data.areas.map((a) => ({ key: a.key, name: tr(a), now: now?.[a.key], then: then?.[a.key] }));
const o = computed(() => page.data.overview);
const before = computed(() => mine.value.at(-2));
const show = async (yes) => { if (await act('PUT', `growth/${last.value.id}`, { for_leaders: yes })) page.reload(); };
const remove = async () => { if (await ask(t('Delete your latest self-check?', 'Ufute tathmini yako ya mwisho?'))) { await act('DELETE', `growth/${last.value.id}`); page.reload(); } };
const diff = (r) => { const d = Math.round((r.now - r.then) * 10) / 10; return d > 0 ? `+${d}` : String(d); };
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Spiritual growth', 'Ukuaji wa kiroho') }}</h1><button class="btn btn-primary" @click="form.reset(blank()); open = true">{{ t('Take the self-check', 'Jitathmini') }}</button></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <p class="mb-0">{{ t('This is a mirror for you, not an exam. Compare yourself with where you were, never with someone else. You choose whether the KDTC administrator sees your results.', 'Hiki ni kioo chako, si mtihani. Jilinganishe na ulipokuwa, si na mtu mwingine. Wewe unachagua kama msimamizi mkuu wa KDTC aone matokeo yako.') }}</p>

        <RouterLink v-if="can.admin" class="btn btn-outline-primary justify-self-start" :to="{ name: 'growth-analysis' }">{{ t('Open the analysis of members', 'Fungua uchambuzi wa wanachama') }}</RouterLink>
        <div v-if="last" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('My summary and what to do', 'Muhtasari wangu na la kufanya') }}</h2><GrowthSummary :check="last" :before="before" :areas="page.data.areas" :advice="page.data.advice" /></div></div>

        <div class="row g-4">
            <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-1">{{ t('My self-check', 'Tathmini yangu') }}</h2>
                <template v-if="last"><p class="small text-secondary">{{ date(last.taken_on) }}<template v-if="mine.length > 1"> · {{ t('mark shows your first, ', 'alama inaonyesha ya kwanza, ') }}{{ date(first.taken_on) }}</template> · {{ t('out of 5', 'kati ya 5') }}</p>
                    <div v-for="r in rows(last.areas, mine.length > 1 ? first.areas : null)" :key="r.key" class="mb-3"><div class="d-flex justify-content-between"><span>{{ r.name }}</span><span><b class="num">{{ r.now }}</b><span v-if="r.then" class="small text-secondary"> ({{ diff(r) }})</span></span></div><div class="track"><i :style="{ width: (r.now / 5) * 100 + '%', background: IN }"></i><u v-if="r.then" :style="{ left: (r.then / 5) * 100 + '%' }"></u></div></div>
                    <p class="small mb-2">{{ last.for_leaders ? t('The KDTC administrator can see these results.', 'Msimamizi mkuu wa KDTC anaweza kuona matokeo haya.') : t('Only you see these results, unless you shared them with your class teacher.', 'Ni wewe tu unayeona matokeo haya, isipokuwa kama umemshirikisha mwalimu wa darasa lako.') }} <button class="btn btn-link p-0 align-baseline" @click="show(!last.for_leaders)">{{ last.for_leaders ? t('Make private', 'Weka faragha') : t('Let the administrator see and help me', 'Mruhusu msimamizi aone na kunisaidia') }}</button></p>
                    <p v-if="page.data.due" class="fw-bold mb-2">{{ t('The time has come. Take it again to see your growth.', 'Muda umefika. Jitathmini tena uone ulivyokua.') }}</p><button class="btn btn-sm btn-outline-danger" @click="remove">{{ t('Delete this one', 'Futa hii') }}</button></template>
                <p v-else-if="page.ready" class="text-secondary mb-0">{{ t(`It takes about three minutes. Repeat it every ${rule('growth_days')} days to see how you are growing.`, `Inachukua kama dakika tatu. Rudia kila baada ya siku ${rule('growth_days')} uone unavyokua.`) }}</p></div></div></div>
            <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h2 class="card-title mb-3">{{ t('Steps on my journey', 'Hatua za safari yangu') }}</h2><div v-for="(label, k) in STEPS" :key="k" class="list-row"><span>{{ label() }}</span><span class="badge" :class="page.data.steps[k] ? 'b-ok' : 'b-plain'">{{ page.data.steps[k] ? t('Yes', 'Ndiyo') : t('Not yet', 'Bado') }}</span></div></div></div></div>
        </div>

        <div v-if="page.data.shared.length" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Shared with you by your students', 'Wanafunzi wako wamekushirikisha') }}</h2><p class="small text-secondary">{{ t('Shared in trust. Use it to encourage and pray, and do not pass it on.', 'Wamekushirikisha kwa kukuamini. Itumie kuwatia moyo na kuwaombea, usiipeleke kwa wengine.') }}</p><div v-for="c in page.data.shared" :key="c.id" class="list-row"><div><b>{{ c.name }}</b> <span class="small text-secondary">{{ date(c.taken_on) }}</span><div class="small">{{ rows(c.areas).map((r) => `${r.name} ${r.now}`).join(' · ') }}</div><div v-if="c.next_step" class="small words"><b>{{ t('Next step:', 'Hatua inayofuata:') }}</b> {{ c.next_step }}</div></div></div></div></div>

        <template v-if="o"><h2 class="mb-0">{{ t('KDTC as a whole', 'KDTC kwa ujumla') }}</h2><p class="text-secondary mb-0">{{ t(`Totals only. Averages appear when at least ${o.least} people have answered.`, `Jumla tu. Wastani unaonekana watu ${o.least} au zaidi wakijibu.`) }}</p>
            <div class="row g-4">
                <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h3 class="card-title mb-3">{{ t('Where people are on the journey', 'Watu walipo kwenye safari') }}</h3><div v-for="(label, k) in STEPS" :key="k" class="mb-3"><div class="d-flex justify-content-between gap-2"><span>{{ label() }}</span><b class="num">{{ o.steps[k] }} / {{ o.members }}</b></div><div class="track"><i :style="{ width: (o.members ? o.steps[k] / o.members : 0) * 100 + '%', background: IN }"></i></div></div></div></div></div>
                <div class="col-xl-6"><div class="card h-100"><div class="card-body"><h3 class="card-title mb-1">{{ t('Average of the self-checks', 'Wastani wa tathmini') }}</h3><p class="small text-secondary">{{ o.took_part }} / {{ o.members }} {{ t('answered in the last six months', 'wamejibu ndani ya miezi sita') }}</p>
                    <template v-if="o.last"><p class="small">{{ t(`The same ${o.compared} people, first check (mark) and latest check (bar), out of 5.`, `Watu ${o.compared} walewale: tathmini ya kwanza (alama) na ya mwisho (mstari), kati ya 5.`) }}</p><div v-for="r in rows(o.last, o.first)" :key="r.key" class="mb-3"><div class="d-flex justify-content-between"><span>{{ r.name }}</span><span><b class="num">{{ r.now }}</b> <span class="small text-secondary">({{ diff(r) }})</span></span></div><div class="track"><i :style="{ width: (r.now / 5) * 100 + '%', background: IN }"></i><u :style="{ left: (r.then / 5) * 100 + '%' }"></u></div></div></template>
                    <div v-else-if="o.now"><div v-for="r in rows(o.now)" :key="r.key" class="mb-3"><div class="d-flex justify-content-between"><span>{{ r.name }}</span><b class="num">{{ r.now }}</b></div><div class="track"><i :style="{ width: (r.now / 5) * 100 + '%', background: IN }"></i></div></div></div>
                    <p v-else class="mb-0">{{ t('Not enough answers yet to show an average.', 'Bado majibu hayatoshi kuonyesha wastani.') }}</p></div></div></div>
            </div></template>

        <AppModal v-if="open" :title="t('In the last three months…', 'Katika miezi mitatu iliyopita…')" @close="open = false"><form class="d-grid gap-4" @submit.prevent="send">
            <fieldset v-for="a in page.data.areas" :key="a.key"><legend class="h5">{{ tr(a) }}</legend><div v-for="i in a.items" :key="i.key" class="mb-3"><div :id="'q' + i.key" class="mb-2">{{ tr(i, 'text') }}</div><div class="scale" role="radiogroup" :aria-labelledby="'q' + i.key"><template v-for="(word, n) in scale" :key="n"><input :id="i.key + n" v-model="form.data.answers[i.key]" type="radio" class="btn-check" :name="i.key" :value="n + 1"><label :for="i.key + n" class="btn btn-outline-primary">{{ word }}</label></template></div></div></fieldset>
            <FormField name="next_step" type="textarea" :form="form" :label="t('One step I will take in the next three months (optional)', 'Hatua moja nitakayochukua miezi mitatu ijayo (si lazima)')" maxlength="500" />
            <FormField v-if="page.data.has_teacher" name="shared" type="checkbox" :form="form" :label="t('Let my class teacher see this, so they can encourage and pray with me', 'Mruhusu mwalimu wa darasa langu aone hii, ili anitie moyo na kuomba nami')" />
            <fieldset><legend class="h5">{{ t('Who may see your results?', 'Nani aone matokeo yako?') }}</legend><p class="small mb-2">{{ t('If you agree, the KDTC administrator sees your name, your answers and your next step, so they can advise and pray with you. You can change this at any time.', 'Ukikubali, msimamizi mkuu wa KDTC ataona jina lako, majibu yako na hatua yako inayofuata, ili akushauri na kuomba nawe. Unaweza kubadilisha wakati wowote.') }}</p>
                <div v-for="[v, l] in [[true, t('Yes, the administrator may see them and help me', 'Ndiyo, msimamizi aone na kunisaidia')], [false, t('No, keep them private', 'Hapana, yabaki faragha')]]" :key="String(v)" class="form-check py-1"><input :id="'see' + v" v-model="form.data.for_leaders" type="radio" name="see" class="form-check-input" :value="v"><label :for="'see' + v" class="form-check-label">{{ l }}</label></div></fieldset>
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button>
        </form></AppModal>
        <AppModal v-if="finished && last" :title="t('Your summary', 'Muhtasari wako')" @close="finished = false"><GrowthSummary :check="last" :before="before" :areas="page.data.areas" :advice="page.data.advice" @click="$event.target.closest('a') && (finished = false)" /></AppModal>
    </div>
</template>

<style scoped>
.track { position: relative; height: 12px; border-radius: 0 4px 4px 0; background: var(--c-track); } .track i { display: block; height: 100%; border-radius: 0 4px 4px 0; } .track u { position: absolute; top: -4px; width: 4px; height: 20px; margin-left: -2px; border-radius: 2px; background: var(--k-deep); outline: 2px solid #fffdf7; }
.scale { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 4px; } .scale .btn { padding: .3rem .1rem; font-size: .82rem; line-height: 1.1; min-height: 48px; }
</style>

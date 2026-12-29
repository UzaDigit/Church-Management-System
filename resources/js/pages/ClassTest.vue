<script setup>
import { computed, nextTick, ref } from 'vue';
import { useRoute } from 'vue-router';
import { api, ask, usePage } from '../store';
import { t, tr } from '../i18n';
/** The test of a class: questions from every lesson, then the result. Whoever has not passed tries again, each time with other questions from the server. */
const id = Number(useRoute().params.id);
const page = usePage(`classes/${id}/test`, { questions: [], lessons: [], mine: null, pass: 75 });
const result = ref(null); const again = ref(false); const res = computed(() => (again.value ? null : result.value ?? page.data.mine));
const answers = ref({}); const problem = ref(''); const sending = ref(false);
const done = computed(() => Object.keys(answers.value).length); const all = computed(() => page.data.questions.length);
const word = (pair) => pair && t(pair[1] ?? pair[0], pair[0]);
const by = (rows) => page.data.lessons.map((l) => ({ ...l, rows: rows.map((r, i) => ({ ...r, i })).filter((r) => r.week === l.week) })).filter((l) => l.rows.length);
const top = () => nextTick(() => document.getElementById('test-top')?.scrollIntoView({ block: 'start' }));
const send = async () => {
    problem.value = '';
    const first = page.data.questions.findIndex((q, i) => answers.value[i] === undefined);
    if (first >= 0) { problem.value = t(`Question ${first + 1} has no answer yet.`, `Swali la ${first + 1} bado halijajibiwa.`); document.getElementById(`q-${first}`)?.scrollIntoView({ block: 'center' }); return; }
    if (!await ask(t('Send your answers? The result appears at once.', 'Utume majibu yako? Matokeo yataonekana hapo hapo.'))) return;
    sending.value = true;
    try { const r = (await api('POST', `classes/${id}/test`, { version: page.data.version, answers: page.data.questions.map((q, i) => answers.value[i]) })).result; result.value = r; again.value = false; answers.value = {}; top(); } catch (e) { problem.value = e.message; if (e.status === 409) { answers.value = {}; again.value = false; page.reload(); } } finally { sending.value = false; }
};
const retry = async () => { answers.value = {}; await page.reload(); again.value = !page.problem; top(); };
const lessonOf = (n) => tr(page.data.lessons.find((l) => l.week === n), 'title');
const weak = computed(() => [...new Set((res.value?.rows ?? []).filter((r) => !r.ok).map((r) => r.week))].sort((a, b) => a - b));
</script>

<template>
    <div id="test-top" class="sheet">
        <RouterLink :to="{ name: 'classes', query: { class: id } }" class="fw-bold">‹ {{ t('Back to the class', 'Rudi kwenye darasa') }}</RouterLink>
        <h1 class="mt-2 mb-3">{{ t('Test of the class', 'Jaribio la darasa') }}</h1>
        <p v-if="page.problem" class="text-danger">{{ page.problem }}</p>
        <template v-if="res">
            <div class="mark" :class="{ good: res.passed }" role="status"><div class="num">{{ res.percent }}%</div><div><h2>{{ res.passed ? t('You passed. Well done!', 'Umefaulu. Hongera!') : t('Not yet. Try again.', 'Bado hujafaulu. Jaribu tena.') }}</h2><p class="mb-0">{{ t(`${res.right} right of ${res.total}. The pass mark is ${res.pass}%.`, `Umepata ${res.right} kati ya ${res.total}. Alama ya kufaulu ni ${res.pass}%.`) }}<template v-if="res.tries > 1"> {{ t(`Your best is ${res.best}%, after ${res.tries} tries.`, `Alama yako ya juu ni ${res.best}%, baada ya mara ${res.tries}.`) }}</template></p></div></div>
            <p v-if="weak.length" class="mt-3 mb-0"><b>{{ t('Read again: ', 'Soma tena: ') }}</b>{{ weak.map((n) => `${n}. ${lessonOf(n)}`).join('; ') }}</p>
            <div v-if="!res.passed" class="d-flex flex-wrap align-items-center gap-2 my-3"><button class="btn btn-primary" @click="retry">{{ t('Try again', 'Jaribu tena') }}</button><span class="text-secondary">{{ t('You get other questions. Try as often as you need.', 'Utapata maswali mengine. Jaribu mara nyingi upendavyo.') }}</span></div>
            <section v-for="l in by(res.rows)" :key="l.week"><h3>{{ l.week }}. {{ tr(l, 'title') }}</h3><div v-for="r in l.rows" :key="r.i" class="q"><p class="mb-1"><b>{{ r.i + 1 }}. {{ t(r.en ?? r.sw, r.sw) }}</b></p><p class="mb-0" :class="r.ok ? 'yes' : 'no'">{{ r.ok ? '✓' : '✗' }} {{ t('Your answer: ', 'Jibu lako: ') }}{{ word(r.mine) }}</p><p v-if="!r.ok && r.right" class="mb-0">{{ t('Right answer: ', 'Jibu sahihi: ') }}<b>{{ word(r.right) }}</b></p></div></section>
            <p v-if="!res.passed" class="text-secondary mt-3">{{ t('The right answers are shown once you pass.', 'Majibu sahihi yataonekana ukifaulu.') }}</p>
        </template>
        <form v-else-if="page.ready" @submit.prevent="send">
            <p>{{ t(`${all} questions from all ${page.data.lessons.length} lessons. The pass mark is ${page.data.pass}%. Choose one answer for each. You may try as often as you need, and the questions change each time.`, `Maswali ${all} kutoka masomo yote ${page.data.lessons.length}. Alama ya kufaulu ni ${page.data.pass}%. Chagua jibu moja kwa kila swali. Unaweza kujaribu mara nyingi upendavyo, na maswali hubadilika kila mara.`) }}</p>
            <section :key="page.data.version"><fieldset v-for="(q, i) in page.data.questions" :id="`q-${i}`" :key="i" class="q"><legend>{{ i + 1 }}. {{ t(q.en, q.sw) }}</legend><label v-for="(a, k) in q.answers" :key="k" class="pick" :class="{ on: answers[i] === k }"><input v-model="answers[i]" type="radio" :name="`q${i}`" :value="k"><span>{{ t(a.en, a.sw) }}</span></label></fieldset></section>
            <div class="foot"><p v-if="problem" class="text-danger mb-2" role="alert">{{ problem }}</p><div class="d-flex align-items-center justify-content-between gap-3"><b>{{ t(`${done} of ${all} answered`, `Umejibu ${done} kati ya ${all}`) }}</b><button class="btn btn-primary" :disabled="sending">{{ t('Send my answers', 'Tuma majibu') }}</button></div></div>
        </form>
    </div>
</template>

<style scoped>
.sheet { max-width: 760px; scroll-margin-top: 90px; } h3 { font-size: 1.2rem; margin: 1.8rem 0 .7rem; color: var(--t-act); } h2 { font-size: 1.5rem; margin: 0 0 .2rem; }
.q { margin: 0 0 1.2rem; min-width: 0; scroll-margin: 120px; } legend { font-size: 1.08rem; font-weight: 700; margin-bottom: .5rem; line-height: 1.35; }
.pick { display: flex; align-items: center; gap: .8rem; min-height: 50px; padding: .55rem .9rem; margin-bottom: .45rem; border: 1px solid var(--c-line); border-radius: .6rem; background: var(--c-card); cursor: pointer; line-height: 1.3; } .pick input { flex: none; width: 20px; height: 20px; accent-color: var(--k-act); } .pick.on { border-color: var(--k-gold); box-shadow: inset 0 0 0 2px var(--k-gold); font-weight: 700; } .pick:focus-within { outline: 3px solid var(--k-gold); outline-offset: 2px; }
.foot { position: sticky; bottom: 0; background: var(--c-soft); padding: .8rem 1rem; border-radius: .8rem .8rem 0 0; z-index: 5; } @media (max-width: 991px) { .foot { bottom: 50px; padding-bottom: 1.4rem; } }
.mark { display: flex; flex-wrap: wrap; align-items: center; gap: .8rem 1.4rem; padding: 1.3rem 1.4rem; border-radius: 1rem; background: var(--c-note); } .mark.good { background: var(--k-teal); color: var(--k-cream); } .num { font-size: 3.6rem; font-weight: 900; line-height: 1; } .good .num { color: var(--k-gold); } .mark > div:last-child { flex: 1 1 230px; } .yes { color: var(--t-act); } .no { color: var(--t-bad); }
</style>

<script setup>
import { computed, nextTick, ref } from 'vue';
import { useRoute } from 'vue-router';
import { usePage } from '../store';
import TestSheet from '../components/TestSheet.vue';
import { t, tr } from '../i18n';
/** The test of a class: questions from every lesson, then the result. Whoever has not passed tries again, each time with other questions from the server. */
const id = Number(useRoute().params.id);
const page = usePage(`classes/${id}/test`, { questions: [], lessons: [], mine: null, pass: 75, growth: null });
const result = ref(null); const again = ref(false); const res = computed(() => (again.value ? null : result.value ?? page.data.mine));
const all = computed(() => page.data.questions.length); const growth = ref(null); const grew = computed(() => growth.value ?? page.data.growth);
const word = (pair) => pair && t(pair[1] ?? pair[0], pair[0]);
const by = (rows) => page.data.lessons.map((l) => ({ ...l, rows: rows.map((r, i) => ({ ...r, i })).filter((r) => r.week === l.week) })).filter((l) => l.rows.length);
const top = () => nextTick(() => document.getElementById('test-top')?.scrollIntoView({ block: 'start' }));
const sent = (r) => { result.value = r.result; growth.value = r.growth; again.value = false; top(); };
const retry = async () => { await page.reload(); again.value = !page.problem; top(); };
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
            <section v-if="grew" class="grew"><h2>{{ t('Before and after the class', 'Kabla na baada ya darasa') }}</h2><div class="pair"><div><b>{{ grew.before }}%</b>{{ t('before the class', 'kabla ya darasa') }}</div><div><b>{{ grew.after }}%</b>{{ t('after, on the first try', 'baada, jaribio la kwanza') }}</div><div><b>{{ grew.change > 0 ? '+' : '' }}{{ grew.change }}</b>{{ t('points', 'alama') }}</div></div><p>{{ grew.change > 0 ? t('You have grown in this class. Thanks be to God!', 'Umekua kupitia darasa hili. Mungu apewe sifa!') : grew.change === 0 ? t('Your mark is the same as before. Read the lessons below again.', 'Alama yako ni ileile ya mwanzo. Soma tena masomo yaliyo hapa chini.') : t('Your mark is lower than before. Read the lessons again and ask your teacher.', 'Alama yako imeshuka. Soma tena masomo na umuulize mwalimu wako.') }}</p>
                <details><summary>{{ t('Lesson by lesson', 'Somo kwa somo') }}</summary><div v-for="l in grew.lessons" :key="l.week" class="list-row"><span>{{ l.week }}. {{ lessonOf(l.week) }}</span><b class="text-nowrap">{{ l.before }}% → {{ l.after }}%</b></div></details></section>
            <p v-if="weak.length" class="mt-3 mb-0"><b>{{ t('Read again: ', 'Soma tena: ') }}</b>{{ weak.map((n) => `${n}. ${lessonOf(n)}`).join('; ') }}</p>
            <div v-if="!res.passed" class="d-flex flex-wrap align-items-center gap-2 my-3"><button class="btn btn-primary" @click="retry">{{ t('Try again', 'Jaribu tena') }}</button><span class="text-secondary">{{ t('You get other questions. Try as often as you need.', 'Utapata maswali mengine. Jaribu mara nyingi upendavyo.') }}</span></div>
            <section v-for="l in by(res.rows)" :key="l.week"><h3>{{ l.week }}. {{ tr(l, 'title') }}</h3><div v-for="r in l.rows" :key="r.i" class="q"><p class="mb-1"><b>{{ r.i + 1 }}. {{ t(r.en ?? r.sw, r.sw) }}</b></p><p class="mb-0" :class="r.ok ? 'yes' : 'no'">{{ r.ok ? '✓' : '✗' }} {{ t('Your answer: ', 'Jibu lako: ') }}{{ word(r.mine) }}</p><p v-if="!r.ok && r.right" class="mb-0">{{ t('Right answer: ', 'Jibu sahihi: ') }}<b>{{ word(r.right) }}</b></p></div></section>
            <p v-if="!res.passed" class="text-secondary mt-3">{{ t('The right answers are shown once you pass.', 'Majibu sahihi yataonekana ukifaulu.') }}</p>
        </template>
        <template v-else-if="page.ready"><p>{{ t(`${all} questions from all ${page.data.lessons.length} lessons. The pass mark is ${page.data.pass}%. Choose one answer for each. You may try as often as you need, and the questions change each time.`, `Maswali ${all} kutoka masomo yote ${page.data.lessons.length}. Alama ya kufaulu ni ${page.data.pass}%. Chagua jibu moja kwa kila swali. Unaweza kujaribu mara nyingi upendavyo, na maswali hubadilika kila mara.`) }}</p>
            <TestSheet :url="`classes/${id}/test`" :sheet="page.data" @sent="sent" @stale="again = false; page.reload()" /></template>
    </div>
</template>

<style scoped>
.sheet { max-width: 760px; scroll-margin-top: 90px; } h3 { font-size: 1.2rem; margin: 1.8rem 0 .7rem; color: var(--t-act); } h2 { font-size: 1.5rem; margin: 0 0 .2rem; }
.q { margin: 0 0 1.2rem; min-width: 0; scroll-margin: 120px; }
.grew { margin-top: 1.3rem; padding: 1.2rem 1.3rem; border-radius: 1rem; background: var(--c-soft); } .grew h2 { font-size: 1.25rem; } .pair { display: grid; grid-template-columns: repeat(3, 1fr); gap: .8rem; margin: .8rem 0; line-height: 1.25; } .pair b { display: block; font-size: 1.9rem; line-height: 1.1; } summary { font-weight: 700; cursor: pointer; }
.mark { display: flex; flex-wrap: wrap; align-items: center; gap: .8rem 1.4rem; padding: 1.3rem 1.4rem; border-radius: 1rem; background: var(--c-note); } .mark.good { background: var(--k-teal); color: var(--k-cream); } .num { font-size: 3.6rem; font-weight: 900; line-height: 1; } .good .num { color: var(--k-gold); } .mark > div:last-child { flex: 1 1 230px; } .yes { color: var(--t-act); } .no { color: var(--t-bad); }
</style>

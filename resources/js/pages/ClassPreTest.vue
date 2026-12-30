<script setup>
import { computed, nextTick, ref } from 'vue';
import { useRoute } from 'vue-router';
import { usePage } from '../store';
import TestSheet from '../components/TestSheet.vue';
import { date, t } from '../i18n';
/** The test before a class. It is taken once. The mark and the right answers are shown at once, and after the class it is compared with the first try of the last test. */
const id = Number(useRoute().params.id);
const page = usePage(`classes/${id}/pretest`, { questions: [], lessons: [], mine: null });
const result = ref(null); const res = computed(() => result.value ?? page.data.mine);
const word = (pair) => pair && t(pair[1] ?? pair[0], pair[0]);
const sent = (r) => { result.value = r.result; nextTick(() => window.scrollTo(0, 0)); };
</script>

<template>
    <div class="sheet"><RouterLink :to="{ name: 'classes', query: { class: id } }" class="fw-bold">‹ {{ t('Back to the class', 'Rudi kwenye darasa') }}</RouterLink>
        <h1 class="mt-2 mb-3">{{ t('Pre-Test', 'Jaribio la awali') }}</h1>
        <p v-if="page.problem" class="text-danger">{{ page.problem }}</p>
        <template v-if="res"><div class="mark" role="status"><div class="num">{{ res.percent }}%</div><div><h2>{{ t('This is where you start', 'Hapa ndipo unapoanzia') }}</h2><p class="mb-0">{{ t(`${res.right} right of ${res.total}, on ${date(res.on)}. Now take the lessons. In the test after the class you will see how much you have learned.`, `Umepata ${res.right} kati ya ${res.total}, tarehe ${date(res.on)}. Sasa hudhuria masomo. Kwenye jaribio la baada ya darasa utaona ulivyojifunza.`) }}</p></div></div>
            <RouterLink :to="{ name: 'classes', query: { class: id } }" class="btn btn-primary mt-3">{{ t('Go to the class', 'Nenda darasani') }}</RouterLink>
            <h2 class="mt-4 mb-3">{{ t('The answers', 'Majibu') }}</h2><div v-for="(r, i) in res.rows" :key="i" class="q"><p class="mb-1"><b>{{ i + 1 }}. {{ t(r.en ?? r.sw, r.sw) }}</b></p><p class="mb-0" :class="r.ok ? 'yes' : 'no'">{{ r.ok ? '✓' : '✗' }} {{ t('Your answer: ', 'Jibu lako: ') }}{{ word(r.mine) }}</p><p v-if="!r.ok" class="mb-0">{{ t('Right answer: ', 'Jibu sahihi: ') }}<b>{{ word(r.right) }}</b></p></div></template>
        <template v-else-if="page.ready && page.data.questions.length"><p>{{ t(`${page.data.questions.length} questions about the lessons you are going to learn. Answer what you know today, without looking it up. There is no pass mark, and you take it once.`, `Maswali ${page.data.questions.length} kuhusu masomo utakayojifunza. Jibu unachokijua leo, bila kutafuta majibu. Hakuna alama ya kufaulu, na unalifanya mara moja tu.`) }}</p><TestSheet :url="`classes/${id}/pretest`" :sheet="page.data" @sent="sent" @stale="page.reload()" /></template>
    </div>
</template>

<style scoped>
.sheet { max-width: 760px; } .mark { display: flex; flex-wrap: wrap; align-items: center; gap: .8rem 1.4rem; padding: 1.3rem 1.4rem; border-radius: 1rem; background: var(--k-teal); color: var(--k-cream); } .num { font-size: 2.4rem; font-weight: 900; line-height: 1; color: var(--k-gold); } .mark > div:last-child { flex: 1 1 230px; } h2 { font-size: 1.3rem; margin: 0 0 .2rem; } .q { margin-bottom: 1.2rem; } .yes { color: var(--t-act); } .no { color: var(--t-bad); }
</style>

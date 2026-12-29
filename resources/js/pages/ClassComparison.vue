<script setup>
import { usePage } from '../store';
import FigureBlocks from '../components/FigureBlocks.vue';
import { named, t } from '../i18n';
/** For administrators: what students knew before each class and after it. */
const page = usePage('class-comparison', []);
// What still has to happen before there is something to compare.
const next = (c) => (c.after ? null : !c.test_open ? t('Next: when the lessons are finished, open the test after the class. The change appears as soon as a student has taken it.', 'Kinachofuata: masomo yakiisha, fungua jaribio la baada ya darasa. Mabadiliko yataonekana mara mwanafunzi akilifanya.') : t('The test after the class is open. The change appears as soon as a student has taken it.', 'Jaribio la baada ya darasa limefunguliwa. Mabadiliko yataonekana mara mwanafunzi akilifanya.'));
</script>

<template>
    <div class="d-grid gap-4"><div><h1 class="mb-1">{{ t('Pre-Test and test results', 'Jaribio la awali na matokeo') }}</h1><p class="mb-0">{{ t('How much each student has learned: the Pre-Test against the first try after the class.', 'Kila mwanafunzi amejifunza kiasi gani: jaribio la awali likilinganishwa na jaribio la kwanza baada ya darasa.') }}</p></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p><p v-if="page.ready && !page.data.length" class="mb-0">{{ t('No class has students yet.', 'Bado hakuna darasa lenye wanafunzi.') }}</p>
        <section v-for="c in page.data" :key="c.id" class="card"><div class="card-body"><h2 class="card-title">{{ named(c) }}</h2>
            <template v-if="c.blocks.length"><p v-if="next(c)" class="note">{{ next(c) }}</p><FigureBlocks :blocks="c.blocks" /></template><p v-else>{{ c.pre_open ? t('The Pre-Test is open. Nobody has taken it yet.', 'Jaribio la awali limefunguliwa. Bado hakuna aliyelifanya.') : t('The Pre-Test is not open yet.', 'Jaribio la awali bado halijafunguliwa.') }}</p>
            <div class="d-flex flex-wrap gap-2 mt-4"><a v-if="c.blocks.length" class="btn btn-primary" :href="`/export/class-comparison/${c.id}.docx`">{{ t('Download in Word', 'Pakua kwa Word') }}</a><RouterLink class="btn btn-outline-primary" :to="{ name: 'class-questions', params: { id: c.id } }">{{ t('Questions, and opening the tests', 'Maswali, na kufungua majaribio') }}</RouterLink></div></div></section>
    </div>
</template>

<style scoped>
.note { background: var(--c-note); border-radius: .6rem; padding: .7rem .9rem; }
</style>

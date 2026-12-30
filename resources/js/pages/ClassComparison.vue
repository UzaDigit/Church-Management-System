<script setup>
import { computed, ref } from 'vue';
import { act, ask, store, usePage } from '../store';
import FigureBlocks from '../components/FigureBlocks.vue';
import { date, named, t } from '../i18n';
/** For administrators: opens and closes the two tests of every class, and shows what the students knew before it and after it. */
const page = usePage('class-comparison', []);
const all = ref(false); const busy = (c) => c.students || c.taken || c.after; const empty = computed(() => (page.data.some(busy) ? page.data.filter((c) => !busy(c)).length : 0)); const rows = computed(() => (empty.value && !all.value ? page.data.filter(busy) : page.data));
const TESTS = [
    { key: 'pre_open', url: 'pretest', n: 'taken', name: () => t('Pre-Test', 'Jaribio la awali'), when: () => t('Once, before the second lesson', 'Mara moja, kabla ya somo la pili') },
    { key: 'test_open', url: 'test/open', n: 'after', name: () => t('Test after the class', 'Jaribio la baada ya darasa'), when: () => t('After the last lesson, as often as needed', 'Baada ya somo la mwisho, mara nyingi upendavyo') },
];
// The Pre-Test follows the start of the class until somebody presses its switch.
const auto = (c) => (c.pre_own ? null : c.pre_open ? t('Opened by itself, before the class starts', 'Limejifungua lenyewe, kabla ya darasa kuanza') : c.pre_day ? t(`Opens by itself on ${date(c.pre_day)}`, `Litajifungua lenyewe ${date(c.pre_day)}`) : t('Opens by itself a week before the class, once its dates are set', 'Litajifungua lenyewe wiki moja kabla ya darasa, ratiba ikishapangwa'));
const free = async (c) => { if (await act('PUT', `classes/${c.id}/pretest`, { open: null })) page.reload(); };
const flip = async (c, x) => {
    const on = !c[x.key];
    const early = on && x.key === 'test_open' && c.finishing ? t(' The last lesson is already open, so students can take it at once.', ' Somo la mwisho tayari limefunguliwa, hivyo wanafunzi wataweza kulifanya mara moja.') : '';
    if (!await ask(on ? t(`Open the ${x.key === 'pre_open' ? 'Pre-Test' : 'test after the class'} of ${named(c)} to its students?${early}`, `Ufungue ${x.name().toLowerCase()} la ${named(c)} kwa wanafunzi wake?${early}`) : t('Close this test? Results already in are kept.', 'Ufunge jaribio hili? Matokeo yaliyopo yanabaki.'))) return;
    if (await act('PUT', `classes/${c.id}/${x.url}`, { open: on })) page.reload();
};
</script>

<template>
    <div class="d-grid gap-4"><div><h1 class="mb-1">{{ t('Tests of the classes', 'Majaribio ya madarasa') }}</h1><p class="mb-0">{{ t('Open or close the tests of each class here, and see the results below them.', 'Fungua au funga majaribio ya kila darasa hapa, na uone matokeo chini yake.') }}</p></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p><p v-if="page.ready && !page.data.length" class="mb-0">{{ t('There is no open class.', 'Hakuna darasa lililo wazi.') }}</p>
        <button v-if="empty && !all" type="button" class="btn btn-outline-primary fold" @click="all = true">{{ t(`Show ${empty} more: classes without students`, `Onyesha ${empty} zaidi: madarasa yasiyo na wanafunzi`) }}</button>
        <section v-for="c in rows" :key="c.id" class="card"><div class="card-body"><h2 class="card-title mb-0">{{ named(c) }}</h2><p class="small mb-3">{{ t(`Students: ${c.students}`, `Wanafunzi: ${c.students}`) }}</p>
            <div class="tests"><div v-for="x in TESTS" :key="x.key" class="test" :class="{ on: c[x.key] }"><div><b>{{ x.name() }}</b><span class="badge" :class="c[x.key] ? 'b-ok' : 'b-plain'">{{ c[x.key] ? t('Open', 'Limefunguliwa') : t('Closed', 'Limefungwa') }}</span><small>{{ x.when() }}. {{ t(`Taken by ${c[x.n]}`, `Waliofanya: ${c[x.n]}`) }}</small><template v-if="x.key === 'pre_open' && c.is_open"><small v-if="auto(c)" class="auto">{{ auto(c) }}</small><button v-else type="button" class="btn btn-link p-0 auto" :disabled="store.busy" @click="free(c)">{{ t('Set by hand. Make it automatic', 'Imewekwa kwa mkono. Iwe ya kujiendesha') }}</button></template></div><button type="button" class="btn" :class="c[x.key] ? 'btn-outline-primary' : 'btn-primary'" :disabled="store.busy || (!c[x.key] && (c.missing.length > 0 || !c.is_open))" @click="flip(c, x)">{{ c[x.key] ? t('Close', 'Funga') : t('Open', 'Fungua') }}</button></div></div>
            <p v-if="c.missing.length" class="small text-danger mt-2 mb-0">{{ t(`Lessons without a question: ${c.missing.join(', ')}. Write them first.`, `Masomo yasiyo na swali: ${c.missing.join(', ')}. Yaandike kwanza.`) }}</p>
            <div class="d-flex flex-wrap gap-2 mt-3"><RouterLink class="btn btn-sm btn-outline-primary" :to="{ name: 'class-questions', params: { id: c.id } }">{{ t('Read the questions', 'Soma maswali') }}</RouterLink><a v-if="c.blocks.length" class="btn btn-sm btn-outline-primary" :href="`/export/class-comparison/${c.id}.docx`">{{ t('Download results in Word', 'Pakua matokeo kwa Word') }}</a></div>
            <details v-if="c.blocks.length" class="mt-3"><summary>{{ t('Results and comparison', 'Matokeo na ulinganisho') }}</summary><p v-if="!c.after" class="note">{{ t('The change appears as soon as a student has also taken the test after the class.', 'Mabadiliko yataonekana mara mwanafunzi akifanya pia jaribio la baada ya darasa.') }}</p><FigureBlocks :blocks="c.blocks" /></details></div></section>
    </div>
</template>

<style scoped>
.fold { order: 1; }
.note { background: var(--c-note); border-radius: .6rem; padding: .7rem .9rem; } summary { min-height: 44px; display: list-item; align-content: center; font-weight: 700; color: var(--t-act); cursor: pointer; }
.tests { display: grid; gap: .7rem; } .test { display: flex; align-items: center; justify-content: space-between; gap: .9rem; padding: .85rem 1rem; border-radius: .7rem; background: var(--c-soft); line-height: 1.3; } .test.on { box-shadow: inset 0 0 0 2px var(--k-gold); } .test b { margin-right: .5rem; } .test small { display: block; margin-top: .25rem; color: var(--t-dim); } .test > .btn { flex-shrink: 0; } .test .auto { color: var(--t-act); font-weight: 700; font-size: .95rem; text-align: left; }
@media (min-width: 900px) { .tests { grid-template-columns: 1fr 1fr; } }
</style>

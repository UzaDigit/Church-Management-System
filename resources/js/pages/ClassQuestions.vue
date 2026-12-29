<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { act, ask, can, useForm, usePage } from '../store';
import { t, tr } from '../i18n';
/** For those who teach: the questions of the test, lesson by lesson, and how each student did. Only an administrator changes them. */
const id = Number(useRoute().params.id);
const page = usePage(`classes/${id}/test/all`, { questions: [], lessons: [], students: [], missing: [], open: false, own: false, pass: 75, each: 2 });
const form = useForm({ questions: [], open: false }); const tab = ref('questions'); const changed = ref(false); let filling = false;
const copy = (q) => ({ ...q, en: q.en ?? '', answers_sw: [...q.answers_sw], answers_en: q.answers_sw.map((x, i) => q.answers_en?.[i] ?? '') });
watch(() => page.data, (d) => { filling = true; form.reset({ questions: d.questions.map(copy), open: d.open }); changed.value = false; setTimeout(() => { filling = false; }); });
watch(() => form.data.questions, () => { if (!filling) changed.value = true; }, { deep: true });
const lessons = computed(() => page.data.lessons.map((l) => ({ ...l, rows: form.data.questions.filter((q) => q.week === l.week) })));
const missing = computed(() => lessons.value.filter((l) => !l.rows.length).map((l) => l.week));
const add = (week) => form.data.questions.push({ week, sw: '', en: '', answers_sw: ['', '', ''], answers_en: ['', '', ''] });
const drop = async (q) => { if ((!q.sw && !q.answers_sw.some(Boolean)) || await ask(t('Remove this question?', 'Uondoe swali hili?'))) form.data.questions.splice(form.data.questions.indexOf(q), 1); };
const more = (q) => { q.answers_sw.push(''); q.answers_en.push(''); }; const less = (q, i) => { q.answers_sw.splice(i, 1); q.answers_en.splice(i, 1); };
const wrong = (q) => { const i = form.data.questions.indexOf(q); return Object.entries(form.errors).find(([k]) => k.startsWith(`questions.${i}.`))?.[1]; };
const save = async (open = page.data.open) => { form.data.questions.sort((a, b) => a.week - b.week); form.data.open = open; if (await form.send('PUT', `classes/${id}/test`)) page.reload(); };
const flip = async () => { if (page.data.open || await ask(t(`Open the test? Read every question first. Students take it after the last lesson. The pass mark is ${page.data.pass}%.`, `Ufungue jaribio? Soma maswali yote kwanza. Wanafunzi watalifanya baada ya somo la mwisho. Alama ya kufaulu ni ${page.data.pass}%.`))) save(!page.data.open); };
const reset = async () => { if (await ask(t('Go back to the ready questions? Yours are lost.', 'Urudi kwenye maswali yaliyoandaliwa? Yako yatapotea.')) && await act('DELETE', `classes/${id}/test`)) page.reload(); };
</script>

<template>
    <div class="d-grid gap-3 box">
        <div><RouterLink :to="{ name: 'classes', query: { class: id } }" class="fw-bold">‹ {{ t('Back to the class', 'Rudi kwenye darasa') }}</RouterLink><h1 class="mt-2 mb-0">{{ t('Test of the class', 'Jaribio la darasa') }}</h1></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.ready">
            <div class="state"><div><b>{{ page.data.open ? t('The test is open', 'Jaribio limefunguliwa') : t('The test is not open yet', 'Jaribio bado halijafunguliwa') }}</b><div>{{ t(`${form.data.questions.length} questions, ${page.data.lessons.length - missing.length} of ${page.data.lessons.length} lessons covered. Each try takes ${page.data.each} from every lesson, and they change. Pass mark ${page.data.pass}%.`, `Maswali ${form.data.questions.length}, masomo ${page.data.lessons.length - missing.length} kati ya ${page.data.lessons.length} yamegusiwa. Kila jaribio huchukua ${page.data.each} ya kila somo, na hubadilika. Alama ya kufaulu ${page.data.pass}%.`) }}</div></div><button v-if="can.classes" class="btn" :class="page.data.open ? 'btn-outline-primary' : 'btn-primary'" :disabled="form.sending || (!page.data.open && missing.length > 0)" @click="flip">{{ page.data.open ? t('Close the test', 'Funga jaribio') : t('Open to students', 'Fungua kwa wanafunzi') }}</button></div>
            <p v-if="missing.length" class="mb-0"><b>{{ t('No question yet for lesson: ', 'Bado hakuna swali la somo: ') }}</b>{{ missing.join(', ') }}</p>
            <p v-if="!page.data.own && can.classes && page.data.questions.length" class="text-secondary mb-0">{{ t('These questions were prepared from the topics of the lessons. Read them and change what you want before you open the test.', 'Maswali haya yameandaliwa kutokana na mada za masomo. Yasome na ubadilishe unachotaka kabla ya kufungua jaribio.') }}</p>
            <div class="tabs" role="group"><button type="button" :aria-pressed="tab === 'questions'" @click="tab = 'questions'">{{ t('Questions', 'Maswali') }}</button><button type="button" :aria-pressed="tab === 'results'" @click="tab = 'results'">{{ t('Results', 'Matokeo') }} ({{ page.data.students.filter((s) => s.tries).length }})</button></div>

            <div v-if="tab === 'results'" class="card"><div class="card-body"><div v-for="s in page.data.students" :key="s.id" class="list-row"><div><b>{{ s.name }}</b><div class="small text-secondary">{{ s.tries ? t(`Tries: ${s.tries}`, `Amefanya mara ${s.tries}`) : t('Has not taken it', 'Bado hajafanya') }}<template v-if="s.weak.length">. {{ t('Weak in lesson: ', 'Amekosa somo la: ') }}{{ s.weak.join(', ') }}</template></div></div><div class="d-flex align-items-center gap-2"><b v-if="s.best != null" class="num">{{ s.best }}%</b><span v-if="s.tries" class="badge" :class="s.passed ? 'b-ok' : 'b-no'">{{ s.passed ? t('Passed', 'Amefaulu') : t('Not yet', 'Bado') }}</span></div></div><p v-if="!page.data.students.length" class="text-secondary mb-0">{{ t('No students yet.', 'Bado hakuna wanafunzi.') }}</p></div></div>

            <form v-else @submit.prevent="save()"><fieldset :disabled="!can.classes"><section v-for="l in lessons" :key="l.week" class="card mb-3"><div class="card-body"><h2 class="h5">{{ l.week }}. {{ tr(l, 'title') }}</h2>
                <details v-for="(q, n) in l.rows" :key="n" :open="!q.sw || !!wrong(q)"><summary><span>{{ t(q.en || q.sw, q.sw) || t('New question', 'Swali jipya') }}</span><small>{{ t(q.answers_en[0] || q.answers_sw[0], q.answers_sw[0]) }}</small></summary><div class="d-grid gap-2 pt-2 pb-3">
                    <label>{{ t('Question in Swahili', 'Swali kwa Kiswahili') }}<input v-model="q.sw" class="form-control" maxlength="400" required></label><label>{{ t('Question in English', 'Swali kwa Kiingereza') }}<input v-model="q.en" class="form-control" maxlength="400"></label>
                    <div v-for="(a, i) in q.answers_sw" :key="i" class="ans" :class="{ right: !i }"><b>{{ i ? t(`Wrong answer ${i}`, `Jibu lisilo sahihi ${i}`) : t('Right answer', 'Jibu sahihi') }}</b><input v-model="q.answers_sw[i]" class="form-control" maxlength="200" :aria-label="t('In Swahili', 'Kwa Kiswahili')" placeholder="Kiswahili" required><input v-model="q.answers_en[i]" class="form-control" maxlength="200" :aria-label="t('In English', 'Kwa Kiingereza')" placeholder="English"><button v-if="i && q.answers_sw.length > 2" type="button" class="btn btn-link btn-sm text-danger p-0" @click="less(q, i)">{{ t('Remove this answer', 'Ondoa jibu hili') }}</button></div>
                    <p v-if="wrong(q)" class="text-danger mb-0">{{ wrong(q) }}</p><div v-if="can.classes" class="d-flex flex-wrap gap-3"><button v-if="q.answers_sw.length < 5" type="button" class="btn btn-link btn-sm p-0" @click="more(q)">+ {{ t('Another wrong answer', 'Jibu lingine lisilo sahihi') }}</button><button type="button" class="btn btn-link btn-sm text-danger p-0" @click="drop(q)">{{ t('Remove the question', 'Ondoa swali') }}</button></div></div></details>
                <button v-if="can.classes" type="button" class="btn btn-sm btn-outline-primary mt-2" @click="add(l.week)">+ {{ t('Add a question', 'Ongeza swali') }}</button></div></section></fieldset>
                <p v-if="form.problem || form.errors.open" class="text-danger">{{ form.problem || form.errors.open }}</p><div v-if="can.classes" class="d-flex flex-wrap gap-3 align-items-center"><button class="btn btn-primary" :disabled="form.sending || !changed">{{ t('Save the questions', 'Hifadhi maswali') }}</button><button v-if="page.data.own" type="button" class="btn btn-link" @click="reset">{{ t('Back to the ready questions', 'Rudi kwenye maswali yaliyoandaliwa') }}</button></div></form>
        </template>
    </div>
</template>

<style scoped>
.box { max-width: 900px; } .state { display: flex; flex-wrap: wrap; gap: .8rem 1.5rem; align-items: center; background: var(--c-note); border-radius: .8rem; padding: 1rem 1.2rem; } .state > div { flex: 1 1 240px; }
.tabs { display: flex; gap: .4rem; } .tabs button { min-height: 44px; padding: 0 1.1rem; border: 1px solid var(--c-line); border-radius: 99px; background: var(--c-card); color: inherit; font-weight: 700; } .tabs [aria-pressed='true'] { background: var(--k-gold); border-color: var(--k-gold); color: var(--k-ink); }
details { border-top: 1px solid var(--bs-border-color); } summary { padding: .7rem 0; cursor: pointer; font-weight: 700; } summary span { overflow-wrap: anywhere; } summary small { display: block; font-weight: 400; color: var(--t-dim); padding-left: 1.1rem; } label { font-size: .95rem; } .ans { display: grid; gap: .35rem; padding: .7rem .8rem; border-radius: .6rem; background: var(--c-soft); } .ans.right { background: var(--c-ok); } @media (min-width: 700px) { .ans { grid-template-columns: 1fr 1fr; } .ans b, .ans button { grid-column: 1 / -1; justify-self: start; } } .num { font-size: 1.2rem; }
</style>

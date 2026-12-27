<script setup>
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { act, ask, me, useForm, usePage } from '../store';
import { date, t } from '../i18n';
import { lang } from '../growth';
import { printAs } from '../period';
import CallingResult from '../components/CallingResult.vue';
const SIZE = 4;
const page = usePage('calling', { categories: {}, questions: [], tags: {}, limits: {}, mine: [] });
const step = ref(null);   // null: intro or result; 0 and up: question screens, the last one is the tags
const seen = ref(null); const top = ref(null);
const form = useForm({ answers: {}, heart: [], abilities: [], experiences: [] });
const scale = computed(() => [t('Strongly disagree', 'Sikubali kabisa'), t('Disagree', 'Sikubali'), t('Neutral', 'Katikati'), t('Agree', 'Nakubali'), t('Strongly agree', 'Nakubali kabisa')]);
// Statements of one area are spread out, so the pattern does not steer the answers.
const mixed = computed(() => [0, 1, 2].flatMap((n) => page.data.questions.filter((_, i) => i % 3 === n)));
const screens = computed(() => { const list = []; for (let i = 0; i < mixed.value.length; i += SIZE) list.push(mixed.value.slice(i, i + SIZE)); if (list.length > 1 && list.at(-1).length < 3) { const rest = list.pop(); list.at(-1).push(...rest); } return list; });
const answered = computed(() => Object.keys(form.data.answers).length);
const tagging = computed(() => step.value === screens.value.length);
const percent = computed(() => Math.round((answered.value / (page.data.questions.length || 1)) * 100));
const result = computed(() => page.data.mine.find((r) => r.id === seen.value) ?? page.data.mine[0]);
const groups = computed(() => [['heart', t('Heart: who or what do you care about most?', 'Moyo: ni nani au nini unakijali zaidi?')], ['abilities', t('Abilities: what do you do well?', 'Ujuzi: unaweza nini vizuri?')], ['experiences', t('Experiences: what has shaped you?', 'Uliyopitia: ni nini kimekujenga?')]]);
const busy = computed(() => step.value !== null && answered.value > 0);
const up = () => nextTick(() => { scrollTo(0, 0); top.value?.focus({ preventScroll: true }); });
const start = () => { form.reset({ answers: {}, heart: [], abilities: [], experiences: [] }); step.value = 0; up(); };
const next = () => { if (screens.value[step.value].some((q) => !form.data.answers[q.id])) { form.problem = t('Please answer every statement on this screen.', 'Tafadhali jibu kila sentensi kwenye ukurasa huu.'); return; } form.problem = ''; step.value += 1; up(); };
const back = () => { form.problem = ''; step.value -= 1; up(); };
const pick = (g, k) => { const list = form.data[g]; form.data[g] = list.includes(k) ? list.filter((x) => x !== k) : [...list, k]; };
const full = (g) => form.data[g].length >= page.data.limits[g];
const send = async () => { if (await form.send('POST', 'calling')) { await page.reload(); seen.value = null; step.value = null; up(); } };
const leave = async () => { if (!answered.value || await ask(t('Stop now? Your answers will not be saved.', 'Uache sasa? Majibu yako hayatahifadhiwa.'))) { step.value = null; up(); } };
const remove = async () => { if (await ask(t('Delete this result?', 'Ufute matokeo haya?'))) { await act('DELETE', `calling/${result.value.id}`); seen.value = null; page.reload(); } };
const warn = (e) => { if (busy.value) e.preventDefault(); };
addEventListener('beforeunload', warn); onBeforeUnmount(() => removeEventListener('beforeunload', warn));
</script>

<template>
    <div class="d-grid gap-4">
        <h1 ref="top" tabindex="-1" class="mb-0 plain">{{ t('Discover your calling', 'Gundua wito wako') }}</h1>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <template v-if="page.ready && step === null">
            <div v-if="!result" class="card"><div class="card-body d-grid gap-3">
                <p class="fs-5 mb-0">{{ t('Twenty-one short statements help you see where to focus your service, what to watch for, and how to confirm it with others.', 'Sentensi 21 fupi zitakusaidia kuona wapi uweke nguvu kwenye huduma, mambo ya kuangalia, na namna ya kuthibitisha pamoja na wengine.') }}</p>
                <ul class="mb-0"><li>{{ t('It takes about five minutes.', 'Inachukua kama dakika tano.') }}</li><li>{{ t('Answer as you are, not as you wish to be.', 'Jibu kama ulivyo, si kama unavyotamani kuwa.') }}</li><li><b>{{ t('Calling is confirmed in community, with prayer and Scripture. This is a starting point, not the final word.', 'Wito huthibitishwa kwenye ushirika, kwa maombi na Maandiko. Huu ni mwanzo, si uamuzi wa mwisho.') }}</b></li></ul>
                <p class="small text-secondary mb-0">{{ t('Who sees it: the KDTC administrators see your result, so they can place you where you can serve well. Your department leader sees it too, but not your experiences. Nobody else sees your single answers.', 'Nani anaona: wasimamizi wa KDTC wanaona matokeo yako, ili wakupangie mahali unapoweza kuhudumu vizuri. Kiongozi wa idara yako pia anayaona, isipokuwa uliyopitia. Hakuna mwingine anayeona jibu la sentensi moja moja.') }}</p>
                <button class="btn btn-primary justify-self-start" @click="start">{{ t('Begin', 'Anza') }}</button></div></div>
            <template v-else>
                <div class="d-flex flex-wrap align-items-center gap-2 d-print-none"><button class="btn btn-primary" @click="start">{{ t('Take it again', 'Rudia tena') }}</button><button class="btn btn-outline-primary" @click="printAs(`KDTC ${t('calling', 'wito')} ${me.name}`)">{{ t('PDF or print', 'PDF au chapisha') }}</button><button class="btn btn-outline-danger" @click="remove">{{ t('Delete', 'Futa') }}</button></div>
                <div v-if="page.data.mine.length > 1" class="d-print-none"><label class="form-label" for="which">{{ t('Result of', 'Matokeo ya') }}</label><select id="which" class="form-select" :value="result.id" @change="seen = +$event.target.value"><option v-for="r in page.data.mine" :key="r.id" :value="r.id">{{ date(r.date) }}: {{ lang(page.data.categories[r.primary].title) }}</option></select></div>
                <p class="text-secondary mb-0">{{ me.name }} · {{ date(result.date) }} · {{ t('saved', 'imehifadhiwa') }}</p>
                <CallingResult :result="result" :categories="page.data.categories" :tags="page.data.tags" />
            </template>
        </template>

        <form v-else-if="page.ready" class="d-grid gap-4" @submit.prevent="tagging ? send() : next()">
            <div><div class="d-flex justify-content-between small mb-1"><span>{{ tagging ? t('Last step', 'Hatua ya mwisho') : t(`Part ${step + 1} of ${screens.length + 1}`, `Sehemu ya ${step + 1} kati ya ${screens.length + 1}`) }}</span><span>{{ answered }} / {{ page.data.questions.length }}</span></div><div class="progress" role="progressbar" :aria-valuenow="percent" aria-valuemin="0" aria-valuemax="100" :aria-label="t('Statements answered', 'Sentensi ulizojibu')"><div class="progress-bar" :style="{ width: percent + '%' }"></div></div></div>
            <template v-if="!tagging"><div v-for="q in screens[step]" :key="q.id" class="card"><div class="card-body"><div :id="'c' + q.id" class="fs-5 mb-3">{{ lang(q.text) }}</div><div class="scale" role="radiogroup" :aria-labelledby="'c' + q.id"><template v-for="(word, n) in scale" :key="n"><input :id="q.id + '-' + n" v-model="form.data.answers[q.id]" type="radio" class="btn-check" :name="q.id" :value="n + 1"><label :for="q.id + '-' + n" class="btn btn-outline-primary"><b>{{ n + 1 }}</b><span>{{ word }}</span></label></template></div></div></div></template>
            <template v-else><fieldset v-for="[g, label] in groups" :key="g" class="card"><div class="card-body"><legend class="h5 mb-1">{{ label }}</legend><p class="small text-secondary">{{ t(`Choose up to ${page.data.limits[g]}`, `Chagua hadi ${page.data.limits[g]}`) }} · {{ form.data[g].length }} / {{ page.data.limits[g] }}</p><div class="d-flex flex-wrap gap-2"><button v-for="(name, k) in page.data.tags[g]" :key="k" type="button" class="btn chip" :class="form.data[g].includes(k) ? 'btn-primary' : 'btn-outline-primary'" :aria-pressed="form.data[g].includes(k)" :disabled="full(g) && !form.data[g].includes(k)" @click="pick(g, k)">{{ lang(name) }}</button></div></div></fieldset></template>
            <p v-if="form.problem || Object.keys(form.errors).length" class="text-danger mb-0" role="alert">{{ form.problem || Object.values(form.errors)[0] }}</p>
            <div class="d-flex flex-wrap gap-2"><button v-if="step" type="button" class="btn btn-outline-primary" @click="back">{{ t('Back', 'Rudi') }}</button><button class="btn btn-primary flex-grow-1" :disabled="form.sending">{{ tagging ? t('See my result', 'Ona matokeo yangu') : t('Continue', 'Endelea') }}</button></div>
            <button type="button" class="btn btn-link" @click="leave">{{ t('Stop', 'Acha') }}</button>
        </form>
    </div>
</template>

<style scoped>
.plain:focus { outline: 0; } .chip { min-height: 44px; }
.scale { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 4px; } .scale .btn { flex-direction: column; justify-content: flex-start; padding: .4rem .1rem; line-height: 1.1; min-height: 68px; } .scale b { font-size: 1.2rem; } .scale span { font-size: .78rem; font-weight: 500; }
</style>

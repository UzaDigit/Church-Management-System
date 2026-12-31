<script setup>
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { act, ask, me, useForm, usePage } from '../store';
import { date, locale, money, t } from '../i18n';
import { lang } from '../growth';
import { printAs } from '../period';
import CallingResult from '../components/CallingResult.vue';
import FilePreview from '../components/FilePreview.vue';
import LogoPages from '../components/LogoPages.vue';
import SignBox from '../components/SignBox.vue';
import Signatures from '../components/Signatures.vue';
import CallingGift from '../components/CallingGift.vue';
const SIZE = 4;
const page = usePage('calling', { categories: {}, questions: [], tags: {}, limits: {}, mine: [], gift: {}, sample: null });
const example = ref(false); const listing = ref(false);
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
const saving = ref(false); const word = computed(() => `/export/calling/${result.value.id}.docx?lang=${locale.lang}`);
const pdf = async () => { saving.value = false; await nextTick(); printAs(`KDTC ${t('calling', 'wito')} ${me.value.name}`); };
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
    <div class="d-grid gap-4 calling">
        <h1 ref="top" tabindex="-1" class="mb-0 plain" :class="{ has: result && !example }">{{ t('Discover your calling', 'Gundua wito wako') }}</h1>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <template v-if="page.ready && example">
            <div class="sample"><b>{{ t('Example', 'Mfano') }}: {{ page.data.sample.name }}.</b> {{ t('Not a real person. This member answered every statement; below is exactly what you will receive.', 'Si mtu halisi. Mwanachama huyu amejibu sentensi zote; hapa chini ni kile utakachopata.') }}</div>
            <div class="d-flex flex-wrap gap-2 d-print-none"><button class="btn btn-primary" @click="example = false; up()">{{ t('Back', 'Rudi') }}</button><button class="btn btn-outline-primary" @click="printAs('KDTC mfano wa wito')">{{ t('PDF or print', 'PDF au chapisha') }}</button><a class="btn btn-outline-primary" :href="`/export/calling-sample.docx?lang=${locale.lang}`">{{ t('Word document', 'Hati ya Word') }}</a></div>
            <div class="card d-print-none"><div class="card-body"><div class="d-flex justify-content-between align-items-center gap-2"><h2 class="card-title mb-0">{{ t('The 21 answers', 'Majibu 21') }}</h2><button class="btn btn-sm btn-outline-primary" :aria-expanded="listing" @click="listing = !listing">{{ listing ? t('Hide', 'Ficha') : t('Show', 'Onyesha') }}</button></div>
                <template v-if="listing"><div v-for="q in page.data.questions" :key="q.id" class="list-row"><div>{{ lang(q.text) }}</div><span class="badge b-plain">{{ page.data.sample.answers[q.id] }} · {{ scale[page.data.sample.answers[q.id] - 1] }}</span></div></template></div></div>
            <CallingResult :result="page.data.sample.result" :categories="page.data.categories" :tags="page.data.tags" />
        </template>

        <template v-else-if="page.ready && step === null">
            <div v-if="!result" class="card"><div class="card-body d-grid gap-3">
                <p class="fs-5 mb-0">{{ t('Twenty-one short statements help you see where to focus your service, what to watch for, and how to confirm it with others.', 'Sentensi 21 fupi zitakusaidia kuona wapi uweke nguvu kwenye huduma, mambo ya kuangalia, na namna ya kuthibitisha pamoja na wengine.') }}</p>
                <ul class="mb-0"><li>{{ t('It takes about five minutes.', 'Inachukua kama dakika tano.') }}</li><li>{{ t('Answer as you are, not as you wish to be.', 'Jibu kama ulivyo, si kama unavyotamani kuwa.') }}</li><li><b>{{ t('Calling is confirmed in community, with prayer and Scripture. This is a starting point, not the final word.', 'Wito huthibitishwa kwenye ushirika, kwa maombi na Maandiko. Huu ni mwanzo, si uamuzi wa mwisho.') }}</b></li></ul>
                <p class="small text-secondary mb-0">{{ t('Who sees it: the KDTC administrators, and leaders they give this duty, see your result, so they can place you where you can serve well. Your department leader sees it too. Only administrators see your experiences. Nobody else sees your single answers.', 'Nani anaona: wasimamizi wa KDTC, na viongozi waliowapa jukumu hilo, wanaona matokeo yako, ili wakupangie mahali unapoweza kuhudumu vizuri. Kiongozi wa idara yako pia anayaona. Uliyopitia yanaonekana na wasimamizi tu. Hakuna mwingine anayeona jibu la sentensi moja moja.') }}</p>
                <p v-if="!page.data.gift.open" class="mb-0">{{ t(`Answering is free. The full result opens with a one-time gift of ${money(page.data.gift.amount)} that supports KDTC’s ministry.`, `Kujibu ni bure. Matokeo yote yanafunguka kwa sadaka ya mara moja ya ${money(page.data.gift.amount)} inayosaidia huduma ya KDTC.`) }}</p>
                <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" @click="start">{{ t('Begin', 'Anza') }}</button><button class="btn btn-outline-primary" @click="example = true; up()">{{ t('See an example result', 'Ona mfano wa matokeo') }}</button></div></div></div>
            <template v-else-if="result.locked">
                <section class="teaser"><p class="mb-1">{{ t('You have finished. Your first area is', 'Umemaliza. Eneo lako la kwanza ni') }}</p><h2 class="h1 mb-2">{{ lang(page.data.categories[result.primary].title) }}</h2><p class="mb-0">{{ lang(page.data.categories[result.primary].instinct) }}. {{ lang(page.data.categories[result.primary].verse) }}</p></section>
                <CallingGift :key="page.data.gift.amount" :gift="page.data.gift" @sent="page.reload(); up()" />
                <div class="d-flex flex-wrap gap-2"><button class="btn btn-outline-primary" @click="example = true; up()">{{ t('See an example result', 'Ona mfano wa matokeo') }}</button><button class="btn btn-outline-primary" @click="start">{{ t('Take it again', 'Rudia tena') }}</button><button class="btn btn-outline-danger" @click="remove">{{ t('Delete', 'Futa') }}</button></div>
            </template>
            <template v-else>
                <div class="d-flex flex-wrap align-items-center gap-2 d-print-none"><button class="btn btn-primary" @click="start">{{ t('Take it again', 'Rudia tena') }}</button><button class="btn btn-outline-primary" @click="saving = true">{{ t('Sign or download', 'Saini au pakua') }}</button><button class="btn btn-outline-primary" @click="example = true; up()">{{ t('Example', 'Mfano') }}</button><button class="btn btn-outline-danger" @click="remove">{{ t('Delete', 'Futa') }}</button></div>
                <div v-if="page.data.mine.length > 1" class="d-print-none"><label class="form-label" for="which">{{ t('Result of', 'Matokeo ya') }}</label><select id="which" class="form-select" :value="result.id" @change="seen = +$event.target.value"><option v-for="r in page.data.mine" :key="r.id" :value="r.id">{{ date(r.date) }}: {{ lang(page.data.categories[r.primary].title) }}</option></select></div>
                <p class="text-secondary mb-0 d-print-none">{{ me.name }} · {{ date(result.date) }} · {{ t('saved', 'imehifadhiwa') }}</p>
                <LogoPages><header class="head"><b>Kingdom Discipleship Training Centre</b><h2>{{ t('Biblical calling report', 'Ripoti ya wito wa kibiblia') }}</h2><span>{{ me.name }} · {{ date(result.date) }}</span></header>
                    <CallingResult :result="result" :categories="page.data.categories" :tags="page.data.tags" /><div :class="{ 'd-none d-print-block': !result.signed?.length }"><Signatures :people="result.signed" :lines="[['member', t('Member', 'Mwanachama')], ['mentor', t('Leader or mentor', 'Kiongozi au mshauri')]]" /></div></LogoPages>
                <AppModal v-if="saving" :title="t('Sign or download', 'Saini au pakua')" @close="saving = false"><div class="d-grid gap-4"><p class="mb-0">{{ t('Biblical calling report', 'Ripoti ya wito wa kibiblia') }}: <b>{{ date(result.date) }}</b>. {{ t('Your leader or mentor can sign it too.', 'Kiongozi au mshauri wako anaweza kuisaini pia.') }}</p><SignBox kind="calling" :query="`id=${result.id}`" @changed="page.reload()" />
                    <div class="d-grid gap-2"><FilePreview :href="word" :title="t('Biblical calling report', 'Ripoti ya wito wa kibiblia')" /><button type="button" class="btn btn-outline-primary" @click="pdf">{{ t('PDF or print', 'PDF au chapisha') }}</button><a class="btn btn-outline-primary" :href="word">{{ t('Word document', 'Hati ya Word') }}</a></div></div></AppModal>
            </template>
        </template>

        <form v-else-if="page.ready" class="d-grid gap-4" @submit.prevent="tagging ? send() : next()">
            <div><div class="d-flex justify-content-between small mb-1"><span>{{ tagging ? t('Last step', 'Hatua ya mwisho') : t(`Part ${step + 1} of ${screens.length + 1}`, `Sehemu ya ${step + 1} kati ya ${screens.length + 1}`) }}</span><span>{{ answered }} / {{ page.data.questions.length }}</span></div><div class="progress" role="progressbar" :aria-valuenow="percent" aria-valuemin="0" aria-valuemax="100" :aria-label="t('Statements answered', 'Sentensi ulizojibu')"><div class="progress-bar" :style="{ width: percent + '%' }"></div></div></div>
            <template v-if="!tagging"><div v-for="q in screens[step]" :key="q.id" class="card"><div class="card-body"><div :id="'c' + q.id" class="fs-5 mb-3">{{ lang(q.text) }}</div><div class="scale" role="radiogroup" :aria-labelledby="'c' + q.id"><template v-for="(word, n) in scale" :key="n"><input :id="q.id + '-' + n" v-model="form.data.answers[q.id]" type="radio" class="btn-check" :name="q.id" :value="n + 1"><label :for="q.id + '-' + n" class="btn btn-outline-primary"><b>{{ n + 1 }}</b><span>{{ word }}</span></label></template></div></div></div></template>
            <template v-else><fieldset v-for="[g, label] in groups" :key="g" class="card"><div class="card-body"><legend class="h5 mb-1">{{ label }}</legend><p class="small text-secondary">{{ t(`Choose up to ${page.data.limits[g]}`, `Chagua hadi ${page.data.limits[g]}`) }} · {{ form.data[g].length }} / {{ page.data.limits[g] }}</p><div class="d-flex flex-wrap gap-2"><button v-for="[k, name] in Object.entries(page.data.tags[g]).filter(([, x]) => !x.off)" :key="k" type="button" class="btn chip" :class="form.data[g].includes(k) ? 'btn-primary' : 'btn-outline-primary'" :aria-pressed="form.data[g].includes(k)" :disabled="full(g) && !form.data[g].includes(k)" @click="pick(g, k)">{{ lang(name) }}</button></div></div></fieldset></template>
            <p v-if="form.problem || Object.keys(form.errors).length" class="text-danger mb-0" role="alert">{{ form.problem || Object.values(form.errors)[0] }}</p>
            <div class="d-flex flex-wrap gap-2"><button v-if="step" type="button" class="btn btn-outline-primary" @click="back">{{ t('Back', 'Rudi') }}</button><button class="btn btn-primary flex-grow-1" :disabled="form.sending">{{ tagging ? t('See my result', 'Ona matokeo yangu') : t('Continue', 'Endelea') }}</button></div>
            <button type="button" class="btn btn-link" @click="leave">{{ t('Stop', 'Acha') }}</button>
        </form>
    </div>
</template>

<style scoped>
.head { display: none; text-align: center; padding-bottom: .5rem; margin-bottom: 1rem; border-bottom: 3px solid var(--k-gold); line-height: 1.25; } .head h2 { font-size: 1.45rem !important; margin: 0; } @media print { .head { display: block; } h1.has { display: none; } }
.sample { background: var(--k-gold); color: var(--k-ink); border-radius: .5rem; padding: .85rem 1rem; } .teaser { background: var(--k-teal); color: var(--k-cream); border-radius: .75rem; padding: 1.5rem 1.25rem; }
.plain:focus { outline: 0; } .chip { min-height: 44px; }
.scale { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 4px; } .scale .btn { flex-direction: column; justify-content: flex-start; padding: .4rem .1rem; line-height: 1.1; min-height: 68px; } .scale b { font-size: 1.2rem; } .scale span { font-size: .78rem; font-weight: 500; }
@media print { .calling { display: block !important; } .calling > * { margin-bottom: .7rem; } .sample { print-color-adjust: exact; -webkit-print-color-adjust: exact; } }
</style>

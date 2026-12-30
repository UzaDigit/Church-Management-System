<script setup>
import { computed, onMounted, ref } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import { ANSWERS, fields } from '../safari';
import { ask, request, say } from '../store';
import { t } from '../i18n';
/** Every word of the short journey, in both languages. Only what differs from the original is kept. */
const ALL = fields(); const same = (a, b) => a[0] === b[0] && a[1] === b[1];
const part = ref('start'); const texts = ref({}); const questions = ref([]); const ready = ref(false); const busy = ref(false); const problem = ref(''); const was = ref('');
const now = () => JSON.stringify([texts.value, questions.value]);
const fromServer = (own) => { texts.value = Object.fromEntries(ALL.map((f) => [f.path, [...(own.texts[f.path] ?? f.pair)]])); questions.value = (own.questions ?? ANSWERS).map((a) => ({ q: [...a.q], a: [...a.a], words: a.words.join(', ') })); was.value = now(); };
onMounted(async () => { try { fromServer(await request('GET', 'public/safari')); ready.value = true; } catch (e) { problem.value = e.message; } });
const PARTS = computed(() => [['start', t('Welcome', 'Makaribisho')], ...[1, 2, 3, 4].map((n) => [`stop${n}`, t(`Stop ${n}`, `Kituo cha ${n}`)]), ['questions', t('Questions', 'Maswali')]]);
const rows = computed(() => ALL.filter((f) => f.group === part.value)); const changed = (f) => !same(texts.value[f.path], f.pair);
const dirty = computed(() => ready.value && now() !== was.value);
const start = (f) => { texts.value[f.path] = [...f.pair]; };
const save = async () => {
    const low = ALL.find((f) => texts.value[f.path].some((s) => !s.trim())); if (low) { part.value = low.group; problem.value = t(`“${low.label[0]}” is empty. Write it in both languages, or bring back the original words.`, `“${low.label[1]}” iko wazi. Andika kwa lugha zote mbili, au rudisha maneno ya mwanzo.`); return; }
    if (questions.value.some((x) => [...x.q, ...x.a].some((s) => !s.trim()))) { part.value = 'questions'; problem.value = t('A question or an answer is empty. Write it in both languages, or remove it.', 'Kuna swali au jibu lililo wazi. Andika kwa lugha zote mbili, au liondoe.'); return; }
    problem.value = ''; busy.value = true; const list = questions.value.map((x) => ({ q: x.q.map((s) => s.trim()), a: x.a.map((s) => s.trim()), words: x.words.split(',').map((s) => s.trim().toLowerCase()).filter((s) => s.length > 1) }));
    try {
        const r = await request('PUT', 'safari/words', { texts: Object.fromEntries(ALL.filter(changed).map((f) => [f.path, texts.value[f.path].map((s) => s.trim())])), questions: JSON.stringify(list) === JSON.stringify(ANSWERS.map(({ q, a, words }) => ({ q, a, words }))) ? null : list });
        was.value = now(); say(r.message);
    } catch (e) { problem.value = Object.values(e.errors ?? {})[0]?.[0] ?? e.message; } finally { busy.value = false; }
};
const add = () => questions.value.push({ q: ['', ''], a: ['', ''], words: '' });
const drop = async (i) => { if (!questions.value[i].q.some(Boolean) || await ask(t('Remove this question?', 'Uondoe swali hili?'))) questions.value.splice(i, 1); };
onBeforeRouteLeave(async () => !dirty.value || await ask(t('Leave without saving what you changed?', 'Uondoke bila kuhifadhi ulichobadili?')));
</script>

<template>
    <div class="d-grid gap-4"><div class="d-flex flex-wrap align-items-center justify-content-between gap-2"><h1 class="mb-0">{{ t('Words of the short journey', 'Maneno ya Safari Fupi') }}</h1><RouterLink class="btn btn-outline-primary" :to="{ name: 'journey' }">{{ t('See the journey', 'Ona safari') }}</RouterLink></div>
        <p class="mb-0">{{ t('Put two stars around words in a paragraph that should be bold, like **this**. The prayer of salvation is changed in', 'Weka nyota mbili pembeni ya maneno ya aya yanayotakiwa kuwa meusi zaidi, kama **hivi**. Sala ya wokovu inabadilishwa kwenye') }} <RouterLink :to="{ name: 'site', query: { part: 'legal' } }">{{ t('Website and policies', 'Tovuti na sera') }}</RouterLink>.</p>
        <div class="d-flex flex-wrap gap-2"><button v-for="[k, l] in PARTS" :key="k" type="button" class="btn" :class="part === k ? 'btn-dark' : 'btn-outline-primary'" @click="part = k">{{ l }}</button></div>
        <form v-if="ready" class="d-grid gap-3" @submit.prevent="save">
            <template v-if="part !== 'questions'"><div v-for="f in rows" :key="f.path" class="card"><div class="card-body"><div class="d-flex justify-content-between align-items-center gap-2 mb-2"><b>{{ t(f.label[0], f.label[1]) }}</b><button v-if="changed(f)" type="button" class="btn btn-sm btn-outline-primary" @click="start(f)">{{ t('Original words', 'Maneno ya mwanzo') }}</button></div>
                <div class="two"><label v-for="[i, l] in [[1, 'Kiswahili'], [0, 'English']]" :key="i"><span>{{ l }}</span><textarea v-if="f.long" v-model="texts[f.path][i]" class="form-control" rows="5" maxlength="1500"></textarea><input v-else v-model="texts[f.path][i]" class="form-control" maxlength="200"></label></div></div></div></template>
            <template v-else><div v-for="(x, n) in questions" :key="n" class="card"><div class="card-body d-grid gap-2"><div class="d-flex justify-content-between align-items-center gap-2"><b>{{ t(`Question ${n + 1}`, `Swali la ${n + 1}`) }}</b><button type="button" class="btn btn-sm btn-outline-danger" @click="drop(n)">{{ t('Remove', 'Ondoa') }}</button></div>
                <div class="two"><label v-for="[i, l] in [[1, 'Kiswahili'], [0, 'English']]" :key="i"><span>{{ l }}</span><input v-model="x.q[i]" class="form-control mb-2" maxlength="200" :placeholder="t('Question', 'Swali')" :aria-label="`${l}: ${t('Question', 'Swali')}`"><textarea v-model="x.a[i]" class="form-control" rows="5" maxlength="1500" :placeholder="t('Answer', 'Jibu')" :aria-label="`${l}: ${t('Answer', 'Jibu')}`"></textarea></label></div>
                <label><span>{{ t('Words that find this answer when someone types, with commas between them', 'Maneno yanayoleta jibu hili mtu anapoandika, yakitenganishwa kwa mkato') }}</span><input v-model="x.words" class="form-control"></label></div></div><div><button type="button" class="btn btn-outline-primary" @click="add">{{ t('Add a question', 'Ongeza swali') }}</button></div></template>
            <div class="bottom"><p v-if="problem" class="text-danger mb-2" role="alert">{{ problem }}</p><button class="btn btn-primary" :disabled="busy || !dirty">{{ dirty ? t('Save', 'Hifadhi') : t('Everything is saved', 'Yote yamehifadhiwa') }}</button></div></form>
        <p v-else-if="problem" class="text-danger">{{ problem }}</p>
    </div>
</template>

<style scoped>.two { display: grid; gap: .8rem; } label > span { display: block; font-size: .92rem; color: var(--t-dim); font-weight: 700; margin-bottom: .2rem; } @media (min-width: 800px) { .two { grid-template-columns: 1fr 1fr; } } .bottom { position: sticky; bottom: 0; padding: .8rem 0; background: var(--c-page, var(--bs-body-bg)); } @media (max-width: 991px) { .bottom { bottom: 62px; } }</style>

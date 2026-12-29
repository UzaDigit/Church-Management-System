<script setup>
import { computed, ref, watch } from 'vue';
import { api, ask } from '../store';
import { t } from '../i18n';
/** The questions of a test and its answers, sent once all are chosen. For the test before a class and the one after it. */
const props = defineProps({ url: String, sheet: Object }); const emit = defineEmits(['sent', 'stale']);
const answers = ref({}); const problem = ref(''); const sending = ref(false);
const done = computed(() => Object.keys(answers.value).length); const all = computed(() => props.sheet.questions.length);
watch(() => props.sheet.version, () => { answers.value = {}; });
const send = async () => {
    problem.value = '';
    const first = props.sheet.questions.findIndex((q, i) => answers.value[i] === undefined);
    if (first >= 0) { problem.value = t(`Question ${first + 1} has no answer yet.`, `Swali la ${first + 1} bado halijajibiwa.`); document.getElementById(`q-${first}`)?.scrollIntoView({ block: 'center' }); return; }
    if (!await ask(t('Send your answers? The result appears at once.', 'Utume majibu yako? Matokeo yataonekana hapo hapo.'))) return;
    sending.value = true;
    try { emit('sent', await api('POST', props.url, { version: props.sheet.version, answers: props.sheet.questions.map((q, i) => answers.value[i]) })); } catch (e) { problem.value = e.message; if (e.status === 409) { answers.value = {}; emit('stale'); } } finally { sending.value = false; }
};
</script>

<template>
    <form @submit.prevent="send"><section :key="sheet.version"><fieldset v-for="(q, i) in sheet.questions" :id="`q-${i}`" :key="i" class="q"><legend>{{ i + 1 }}. {{ t(q.en, q.sw) }}</legend><label v-for="(a, k) in q.answers" :key="k" class="pick" :class="{ on: answers[i] === k }"><input v-model="answers[i]" type="radio" :name="`q${i}`" :value="k"><span>{{ t(a.en, a.sw) }}</span></label></fieldset></section>
        <div class="foot"><p v-if="problem" class="text-danger mb-2" role="alert">{{ problem }}</p><div class="d-flex align-items-center justify-content-between gap-3"><b>{{ t(`${done} of ${all} answered`, `Umejibu ${done} kati ya ${all}`) }}</b><button class="btn btn-primary" :disabled="sending">{{ t('Send my answers', 'Tuma majibu') }}</button></div></div></form>
</template>

<style scoped>
.q { margin: 0 0 1.2rem; min-width: 0; scroll-margin: 120px; } legend { font-size: 1.08rem; font-weight: 700; margin-bottom: .5rem; line-height: 1.35; }
.pick { display: flex; align-items: center; gap: .8rem; min-height: 50px; padding: .55rem .9rem; margin-bottom: .45rem; border: 1px solid var(--c-line); border-radius: .6rem; background: var(--c-card); cursor: pointer; line-height: 1.3; } .pick input { flex: none; width: 20px; height: 20px; accent-color: var(--k-act); } .pick.on { border-color: var(--k-gold); box-shadow: inset 0 0 0 2px var(--k-gold); font-weight: 700; } .pick:focus-within { outline: 3px solid var(--k-gold); outline-offset: 2px; }
.foot { position: sticky; bottom: 0; background: var(--c-soft); padding: .8rem 1rem; border-radius: .8rem .8rem 0 0; z-index: 5; } @media (max-width: 991px) { .foot { bottom: 50px; padding-bottom: 1.4rem; } }
</style>

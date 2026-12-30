<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, me, store, usePage } from '../store';
import { date, t, tr } from '../i18n';
import { reportTitle } from '../period';
import ReportBody from '../components/ReportBody.vue';
import SignInput from '../components/SignInput.vue';
/** Reports waiting for this person's signature: read, then sign with a finger, a pen or the mouse. */
const route = useRoute();
const list = usePage('sign-reports', { reports: [] });
const waiting = computed(() => list.data.reports.filter((r) => !r.signed));
// The only one waiting opens by itself, and stays open after it is signed.
const only = ref(null); watch(() => list.ready, (ready) => { if (ready && waiting.value.length === 1) only.value = waiting.value[0].id; });
const id = computed(() => Number(route.params.id) || only.value);
const page = usePage(() => (id.value ? `sign-reports/${id.value}` : null), null);
watch(id, (now) => { page.data = null; if (now) page.reload(); });
const mine = computed(() => page.data?.signatures.find((s) => s.user_id === me.value.id));
const pad = ref(null); const agree = ref(false); const problem = ref('');
const sign = async () => {
    const mark = pad.value.value(); problem.value = '';
    if (!mark) { problem.value = t('Sign in the box first.', 'Saini kwanza ndani ya kisanduku.'); return; }
    if (!agree.value) { problem.value = t('Tick that you have read the report.', 'Weka tiki kuwa umeisoma ripoti.'); return; }
    try { await api('POST', `sign-reports/${id.value}`, { ...mark, agree: true }); await Promise.all([page.reload(), list.reload()]); window.scrollTo(0, 0); } catch (e) { problem.value = e.message; }
};
</script>

<template>
    <div class="d-grid gap-4"><div><h1 class="mb-1">{{ t('Reports to sign', 'Ripoti za kusaini') }}</h1><p v-if="list.ready && !list.data.reports.length" class="mb-0">{{ t('No report is waiting for you.', 'Hakuna ripoti inayokusubiri.') }}</p></div>
        <div v-if="list.data.reports.length > 1 || (list.data.reports.length && !id)" class="card d-print-none"><div class="card-body"><div v-for="r in list.data.reports" :key="r.id" class="list-row"><div><b>{{ reportTitle(r) }}</b><div class="small text-secondary">{{ tr(r, 'role') }}</div></div><span v-if="r.signed" class="badge b-ok">{{ t('Signed ', 'Umesaini ') + date(r.signed) }}</span><RouterLink v-if="r.id !== id" class="btn btn-sm" :class="r.signed ? 'btn-outline-primary' : 'btn-primary'" :to="`/app/sign-reports/${r.id}`">{{ r.signed ? t('Read', 'Soma') : t('Read and sign', 'Soma na usaini') }}</RouterLink></div></div></div>
        <p v-if="id && page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.data"><a v-if="mine && !mine.signed" class="btn btn-gold d-print-none justify-self-start" href="#sign">{{ t('Go to signing', 'Nenda kusaini') }}</a><div v-else-if="mine" class="card card-body d-print-none d-grid gap-3"><b>{{ t('You have signed this report. Thank you.', 'Umeshasaini ripoti hii. Asante.') }}</b><RouterLink class="btn btn-primary justify-self-start" to="/app">{{ t('Exit', 'Funga') }}</RouterLink></div><ReportBody :d="page.data" :parts="page.data.parts" />
            <section v-if="mine && !mine.signed" id="sign" class="card d-print-none"><div class="card-body d-grid gap-3"><div><h2 class="h4 mb-1">{{ t('Your signature', 'Saini yako') }}</h2><p class="mb-0">{{ t(`You sign as: ${tr(mine, 'role')}.`, `Unasaini kama: ${tr(mine, 'role')}.`) }}</p></div><SignInput ref="pad" /><div class="form-check"><input id="sr-ok" v-model="agree" type="checkbox" class="form-check-input"><label for="sr-ok" class="form-check-label">{{ t('I have read this report and I agree with it.', 'Nimeisoma ripoti hii na ninakubaliana nayo.') }}</label></div><p v-if="problem" class="text-danger mb-0" role="alert">{{ problem }}</p><div><button class="btn btn-primary btn-lg" :disabled="store.busy" @click="sign">{{ t('Put my signature', 'Weka saini yangu') }}</button></div><p class="small text-secondary mb-0">{{ t('A signature cannot be changed afterwards. If the report is reopened for a correction, you sign again.', 'Saini haiwezi kubadilishwa baadaye. Ripoti ikifunguliwa tena kwa marekebisho, utasaini upya.') }}</p></div></section></template></div>
</template>

<style scoped>#sign { scroll-margin-top: 76px; } .justify-self-start { justify-self: start; }</style>

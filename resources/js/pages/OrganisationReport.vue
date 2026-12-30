<script setup>
import FilePreview from '../components/FilePreview.vue';
import { computed, reactive, ref } from 'vue';
import { act, api, ask, can, usePage } from '../store';
import { date, locale, t, tr } from '../i18n';
import { printAs, reportTitle, usePeriod } from '../period';
import PeriodPicker from '../components/PeriodPicker.vue';
import DepartmentBoard from '../components/DepartmentBoard.vue';
import ReportBody from '../components/ReportBody.vue';
import ReportParts from '../components/ReportParts.vue';
import ReportSigners from '../components/ReportSigners.vue';
import ReportShare from '../components/ReportShare.vue';

const period = usePeriod('quarter');
const page = usePage(() => `kdtc-report?${period.query.value}`, null);
const editing = ref(false); const saving = ref(false); const problem = ref('');
const words = reactive({});
period.onChange(() => { editing.value = false; page.reload(); });
const d = computed(() => page.data); const r = computed(() => d.value.figures); const x = computed(() => d.value.texts);
const key = () => ({ type: d.value.type, year: d.value.year, number: d.value.number });
const title = computed(() => reportTitle(d.value));
// The parts seen on the page also decide what goes into the PDF and the Word file, and what the sharing form begins with.
const ready = computed(() => !!d.value?.completed_on && d.value.signatures.length > 0 && d.value.signatures.every((s) => s.signed));
const panel = ref(null); const chosen = ref(null);
const parts = computed({ get: () => chosen.value ?? d.value?.parts ?? [], set: (v) => { chosen.value = v; } });
const word = computed(() => `/export/kdtc-report.docx?${period.query.value}&lang=${locale.lang}${chosen.value ? `&parts=${parts.value.join(',')}` : ''}`);
const flip = (name) => { panel.value = panel.value === name ? null : name; };

const SECTIONS = computed(() => [
    ['message', t('Message from the leader', 'Ujumbe wa kiongozi')], ['achievements', t('Main achievements', 'Mafanikio makuu')], ['challenges', t('Challenges', 'Changamoto')],
    ['lessons', t('What we learned', 'Tuliyojifunza')], ['plans', t('Plans for the next period', 'Mipango ya kipindi kijacho')], ['thanks', t('Thanks', 'Shukrani')]]);
function edit() {
    const w = x.value;
    Object.assign(words, Object.fromEntries(SECTIONS.value.map(([k]) => [k, w[k] ?? ''])), {
        projects: Object.fromEntries(r.value.projects.map((p) => [p.id, w.projects?.[p.id] ?? ''])),
        departments: Object.fromEntries(r.value.departments.map((p) => [p.id, w.departments?.[p.id] ?? ''])),
        activities: Object.fromEntries(r.value.activities.special.map((a) => [a.id, { note: w.activities?.[a.id]?.note ?? '', people: w.activities?.[a.id]?.people ?? '' }])),
    });
    problem.value = ''; editing.value = true;
}
async function save() {
    saving.value = true; problem.value = '';
    const clean = (o) => Object.fromEntries(Object.entries(o).filter(([, v]) => v));
    const activities = Object.fromEntries(Object.entries(words.activities).filter(([, v]) => v.note || v.people !== '').map(([k, v]) => [k, { note: v.note || null, people: v.people === '' ? null : v.people }]));
    try {
        await api('PUT', 'kdtc-report', { ...key(), texts: { ...Object.fromEntries(SECTIONS.value.map(([k]) => [k, words[k] || null])), projects: clean(words.projects), departments: clean(words.departments), activities } });
        await page.reload(); editing.value = false; scrollTo(0, 0);
    } catch (e) { problem.value = e.message; } finally { saving.value = false; }
}
const complete = async () => { if (await ask(t('Complete this report? Its figures will then stay as they are now.', 'Ukamilishe ripoti hii? Takwimu zake zitabaki kama zilivyo sasa.'))) { await act('POST', 'kdtc-report/complete', key()); page.reload(); } };
const reopen = async () => { if (await ask(t('Reopen this report? Its figures will be worked out again, the signatures are removed, and those it was shared with cannot open it until it is signed again.', 'Uifungue tena ripoti hii? Takwimu zitahesabiwa upya, saini zitaondolewa, na walioshirikishwa hawataiona hadi isainiwe tena.'))) { await act('POST', 'kdtc-report/reopen', key()); page.reload(); } };

</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 d-print-none"><h1>{{ t('KDTC report', 'Ripoti ya KDTC') }}</h1>
            <div v-if="d && !editing" class="d-flex flex-wrap gap-2"><button v-if="can.admin" class="btn" :class="ready ? 'btn-gold' : 'btn-outline-primary waiting'" :aria-expanded="panel === 'share'" @click="flip('share')">{{ t('Share with members', 'Shirikisha wanachama') }}</button><button v-if="can.admin" class="btn btn-outline-primary" :aria-expanded="panel === 'sign'" @click="flip('sign')">{{ t('Signatures', 'Saini') }} {{ d.signatures.length ? `${d.signatures.filter((s) => s.signed).length}/${d.signatures.length}` : '' }}</button><button class="btn btn-outline-primary" :aria-expanded="panel === 'parts'" @click="flip('parts')">{{ t('Choose parts', 'Chagua sehemu') }}<template v-if="parts.length < d.parts.length"> ({{ parts.length }}/{{ d.parts.length }})</template></button><FilePreview :href="word" :title="title" :disabled="!parts.length" /><button class="btn btn-primary" @click="printAs(`KDTC ${title}`)">{{ t('PDF or print', 'PDF au chapisha') }}</button><a class="btn btn-primary" :href="word" :class="{ disabled: !parts.length }">{{ t('Word document', 'Hati ya Word') }}</a><template v-if="can.writeReport"><button class="btn btn-outline-primary" :aria-expanded="panel === 'departments'" @click="flip('departments')">{{ t('Department reports', 'Ripoti za idara') }}</button><button v-if="!d.completed_on" class="btn btn-outline-primary" @click="edit">{{ t('Write the report', 'Andika maelezo') }}</button><button v-if="can.admin && !d.completed_on && r.finished" class="btn btn-outline-primary" @click="complete">{{ t('Complete', 'Kamilisha') }}</button><button v-if="can.admin && d.completed_on" class="btn btn-outline-primary" @click="reopen">{{ t('Reopen', 'Fungua tena') }}</button></template></div></div>
        <PeriodPicker v-if="!editing" :period="period" :kinds="['week', 'month', 'quarter', 'half', 'year']" />
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <div v-if="d && !editing && panel === 'parts'" class="card d-print-none"><div class="card-body d-grid gap-3"><div><h2 class="h5 mb-1">{{ t('Which parts should appear?', 'Sehemu zipi zionekane?') }}</h2><p class="text-secondary mb-0">{{ t('Your choice applies to the page below, the PDF and the Word document.', 'Chaguo lako linahusu ukurasa ulio hapa chini, PDF na hati ya Word.') }}</p></div><ReportParts v-model="parts" :all="d.all_parts" /></div></div>
        <DepartmentBoard v-if="d && !editing && panel === 'departments'" :key="title" class="d-print-none" :period="key()" :closed="!!d.completed_on" @changed="page.reload()" />
        <ReportSigners v-if="d && !editing && (panel === 'sign' || (panel === 'share' && !ready))" :key="title + panel" class="d-print-none" :d="d" :period="key()" :title="title" :sharing="panel === 'share'" @changed="page.reload()" @complete="complete" @exit="panel = null" />
        <div v-if="d && !editing && panel === 'share' && !ready" class="blurred d-print-none" inert aria-hidden="true"><ReportShare :key="title" :period="key()" :title="title" :start="parts" /></div>
        <ReportShare v-if="d && !editing && panel === 'share' && ready" :key="title + 'open'" class="d-print-none" :period="key()" :title="title" :start="parts" />

        <form v-if="d && editing" class="card" @submit.prevent="save"><div class="card-body d-grid gap-4">
            <div><h2 class="h4 mb-1">{{ title }}</h2><p class="text-secondary mb-0">{{ t('Write only the words. The app adds members, growth, attendance and money by itself. Sections left empty do not appear.', 'Andika maelezo tu. Mfumo unaongeza wanachama, ukuaji, mahudhurio na fedha wenyewe. Sehemu ulizoacha wazi hazitaonekana.') }}</p></div>
            <div v-for="[k, label] in SECTIONS" :key="k"><label class="form-label" :for="'w-' + k">{{ label }}</label><textarea :id="'w-' + k" v-model="words[k]" class="form-control" rows="4" maxlength="6000"></textarea></div>
            <fieldset v-if="r.activities.special.length"><legend class="h5">{{ t('Activities', 'Shughuli') }}</legend><div v-for="a in r.activities.special" :key="a.id" class="mb-3"><b>{{ tr(a, 'title') }}</b> <span class="small text-secondary">{{ date(a.starts_on, a.month_only) }}</span><div class="row g-2 mt-0"><div class="col-sm-4"><label class="small" :for="'n-' + a.id">{{ t('People who came, with guests', 'Waliohudhuria, pamoja na wageni') }}</label><input :id="'n-' + a.id" v-model="words.activities[a.id].people" type="number" min="0" class="form-control" :placeholder="String(a.attended)"></div><div class="col-sm-8"><label class="small" :for="'a-' + a.id">{{ t('What was achieved', 'Matokeo yake') }}</label><textarea :id="'a-' + a.id" v-model="words.activities[a.id].note" class="form-control" rows="2" maxlength="2000"></textarea></div></div></div></fieldset>
            <fieldset v-if="r.projects.length"><legend class="h5">{{ t('Results of each project', 'Matokeo ya kila mradi') }}</legend><div v-for="p in r.projects" :key="p.id" class="mb-3"><label class="form-label" :for="'p-' + p.id">{{ tr(p) }}</label><textarea :id="'p-' + p.id" v-model="words.projects[p.id]" class="form-control" rows="2" maxlength="2000"></textarea></div></fieldset>
            <fieldset><legend class="h5">{{ t('What each department did', 'Kazi ya kila idara') }}</legend><p class="text-secondary">{{ t('Leaders write for their own departments, and their words come in by themselves. Write here only what you want to add.', 'Viongozi wanaandika kuhusu idara zao, na maneno yao yanaingia yenyewe. Andika hapa tu unachotaka kuongeza.') }}</p><div v-for="p in r.departments" :key="p.id" class="mb-3"><label class="form-label" :for="'d-' + p.id">{{ tr(p) }}</label><textarea :id="'d-' + p.id" v-model="words.departments[p.id]" class="form-control" rows="2" maxlength="2000"></textarea></div></fieldset>
            <p v-if="problem" class="text-danger mb-0">{{ problem }}</p><div class="d-flex gap-2"><button class="btn btn-primary" :disabled="saving">{{ t('Save', 'Hifadhi') }}</button><button type="button" class="btn btn-outline-primary" @click="editing = false">{{ t('Cancel', 'Ghairi') }}</button></div>
        </div></form>

        <ReportBody v-else-if="d" :d="d" :parts="parts" />
    </div>
</template>

<style scoped>.waiting { border-style: dashed; } .blurred { filter: blur(5px); opacity: .55; pointer-events: none; user-select: none; max-height: 340px; overflow: hidden; }</style>

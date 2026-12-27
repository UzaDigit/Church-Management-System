<script setup>
import { computed, reactive, ref } from 'vue';
import { act, api, ask, can, department, say, usePage } from '../store';
import { CATEGORIES, GROWTH, NATURES, STEPS } from '../labels';
import { date, locale, money, monthShort, t, tr } from '../i18n';
import { IN, OUT } from '../charts';
import { periodName, printAs, usePeriod } from '../period';
import BarList from '../components/BarList.vue';
import ColumnChart from '../components/ColumnChart.vue';
import PeriodPicker from '../components/PeriodPicker.vue';
import StatementBody from '../components/StatementBody.vue';

const period = usePeriod('quarter');
const page = usePage(() => `kdtc-report?${period.query.value}`, null);
const editing = ref(false); const saving = ref(false); const problem = ref('');
const words = reactive({});
period.onChange(() => { editing.value = false; page.reload(); });
const d = computed(() => page.data); const r = computed(() => d.value.figures); const x = computed(() => d.value.texts);
const key = () => ({ type: d.value.type, year: d.value.year, number: d.value.number });
const name = computed(() => periodName(d.value.type, d.value.year, d.value.number));
const title = computed(() => (d.value.type === 'year' ? `${t('Annual Report', 'Ripoti ya Mwaka')} ${d.value.year}` : `${t('Report', 'Ripoti')}: ${name.value}`));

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
const reopen = async () => { if (await ask(t('Reopen this report? Its figures will be worked out again.', 'Uifungue tena ripoti hii? Takwimu zitahesabiwa upya.'))) { await act('POST', 'kdtc-report/reopen', key()); page.reload(); } };

const reached = (a) => x.value.activities?.[a.id]?.people ?? a.attended;
const visits = computed(() => r.value.activities.special.reduce((s, a) => s + +reached(a), 0));
const month = (m) => ({ label: monthShort(m.month), title: `${monthShort(m.month)} ${m.month.slice(0, 4)}` });
const summary = computed(() => { const f = r.value.finance; const m = r.value.members; const n = r.value.activities;
    return locale.lang === 'sw'
        ? `Hadi ${date(r.value.finished ? r.value.to : r.value.made_on)}, KDTC ina wanachama hai ${m.active}, ambapo ${m.joined} walijiunga katika kipindi hiki na ${m.graduated} walimaliza wiki 10 za Safari ya Kugundua Kusudi. Kulikuwa na shughuli maalum ${n.special.length} na miradi ${r.value.projects.length}. Mapato yalikuwa ${money(f.income)} na matumizi ${money(f.spent)}; salio la kufunga ni ${money(f.closing)}.`
        : `By ${date(r.value.finished ? r.value.to : r.value.made_on)}, KDTC had ${m.active} active members; ${m.joined} joined in this period and ${m.graduated} completed the ten weeks of the Purpose Discovery Journey. There were ${n.special.length} special activities and ${r.value.projects.length} projects. Income was ${money(f.income)} and expenses ${money(f.spent)}; the closing balance is ${money(f.closing)}.`; });
const growthRows = computed(() => { const g = r.value.growth; const now = g.last ?? g.now; return now && Object.entries(GROWTH).map(([k, label]) => ({ name: label(), now: now[k], then: g.last ? g.first[k] : null })); });
const change = (g) => { const v = Math.round((g.now - g.then) * 10) / 10; return v > 0 ? `+${v}` : String(v); };
const status = (p) => (p.is_open ? t('In progress', 'Unaendelea') : t('Completed', 'Umekamilika'));
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 d-print-none"><h1>{{ t('KDTC report', 'Ripoti ya KDTC') }}</h1>
            <div v-if="d && !editing" class="d-flex flex-wrap gap-2"><button class="btn btn-primary" @click="printAs(`KDTC ${title}`)">{{ t('PDF or print', 'PDF au chapisha') }}</button><a class="btn btn-primary" :href="`/export/kdtc-report.docx?${period.query.value}&lang=${locale.lang}`">{{ t('Word document', 'Hati ya Word') }}</a><template v-if="can.writeReport"><button v-if="!d.completed_on" class="btn btn-outline-primary" @click="edit">{{ t('Write the report', 'Andika maelezo') }}</button><button v-if="can.admin && !d.completed_on && r.finished" class="btn btn-gold" @click="complete">{{ t('Complete', 'Kamilisha') }}</button><button v-if="can.admin && d.completed_on" class="btn btn-outline-primary" @click="reopen">{{ t('Reopen', 'Fungua tena') }}</button></template></div></div>
        <PeriodPicker v-if="!editing" :period="period" :kinds="['quarter', 'half', 'year']" />
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <form v-if="d && editing" class="card" @submit.prevent="save"><div class="card-body d-grid gap-4">
            <div><h2 class="h4 mb-1">{{ title }}</h2><p class="text-secondary mb-0">{{ t('Write only the words. The app adds members, growth, attendance and money by itself. Sections left empty do not appear.', 'Andika maelezo tu. Mfumo unaongeza wanachama, ukuaji, mahudhurio na fedha wenyewe. Sehemu ulizoacha wazi hazitaonekana.') }}</p></div>
            <div v-for="[k, label] in SECTIONS" :key="k"><label class="form-label" :for="'w-' + k">{{ label }}</label><textarea :id="'w-' + k" v-model="words[k]" class="form-control" rows="4" maxlength="6000"></textarea></div>
            <fieldset v-if="r.activities.special.length"><legend class="h5">{{ t('Activities', 'Shughuli') }}</legend><div v-for="a in r.activities.special" :key="a.id" class="mb-3"><b>{{ tr(a, 'title') }}</b> <span class="small text-secondary">{{ date(a.starts_on, a.month_only) }}</span><div class="row g-2 mt-0"><div class="col-sm-4"><label class="small" :for="'n-' + a.id">{{ t('People who came, with guests', 'Waliohudhuria, pamoja na wageni') }}</label><input :id="'n-' + a.id" v-model="words.activities[a.id].people" type="number" min="0" class="form-control" :placeholder="String(a.attended)"></div><div class="col-sm-8"><label class="small" :for="'a-' + a.id">{{ t('What was achieved', 'Matokeo yake') }}</label><textarea :id="'a-' + a.id" v-model="words.activities[a.id].note" class="form-control" rows="2" maxlength="2000"></textarea></div></div></div></fieldset>
            <fieldset v-if="r.projects.length"><legend class="h5">{{ t('Results of each project', 'Matokeo ya kila mradi') }}</legend><div v-for="p in r.projects" :key="p.id" class="mb-3"><label class="form-label" :for="'p-' + p.id">{{ tr(p) }}</label><textarea :id="'p-' + p.id" v-model="words.projects[p.id]" class="form-control" rows="2" maxlength="2000"></textarea></div></fieldset>
            <fieldset><legend class="h5">{{ t('What each department did', 'Kazi ya kila idara') }}</legend><div v-for="p in r.departments" :key="p.id" class="mb-3"><label class="form-label" :for="'d-' + p.id">{{ tr(p) }}</label><textarea :id="'d-' + p.id" v-model="words.departments[p.id]" class="form-control" rows="2" maxlength="2000"></textarea></div></fieldset>
            <p v-if="problem" class="text-danger mb-0">{{ problem }}</p><div class="d-flex gap-2"><button class="btn btn-primary" :disabled="saving">{{ t('Save', 'Hifadhi') }}</button><button type="button" class="btn btn-outline-primary" @click="editing = false">{{ t('Cancel', 'Ghairi') }}</button></div>
        </div></form>

        <article v-else-if="d" class="report">
            <header class="cover"><img src="/logo.png" alt="KDTC" width="120" height="120"><div class="org">Kingdom Discipleship Training Centre</div><h2>{{ title }}</h2><div>{{ date(r.from) }} – {{ date(r.to) }}</div><div class="mt-3 small">{{ d.completed_on ? t('Completed on ', 'Imekamilishwa ') + date(d.completed_on) + ', ' + d.completed_by : t('Draft, made on ', 'Rasimu, imetolewa ') + date(r.made_on) }}</div></header>
            <div class="inside">
                <p v-if="!r.finished" class="fw-bold">{{ t('This period is not over. Figures are up to ', 'Kipindi hiki hakijaisha. Takwimu ni hadi ') }}{{ date(r.made_on) }}.</p>
                <section v-if="x.message"><h3>{{ t('Message from the leader', 'Ujumbe wa kiongozi') }}</h3><p class="words">{{ x.message }}</p><p class="mb-0"><b>Eng. Kabenda Balete</b><br>{{ t('Founder and Visionary Leader', 'Mwanzilishi na Kiongozi wa Maono') }}</p></section>
                <section><h3>{{ t('Summary', 'Muhtasari') }}</h3><p>{{ summary }}</p><div class="kpis"><div><b>{{ r.members.active }}</b><span>{{ t('Active members', 'Wanachama hai') }}</span></div><div><b>{{ r.members.graduated }}</b><span>{{ t('Completed ten weeks', 'Wamemaliza wiki 10') }}</span></div><div><b>{{ r.activities.held }}</b><span>{{ t('Activities held', 'Shughuli zilizofanyika') }}</span></div><div><b class="num">{{ money(r.finance.closing) }}</b><span>{{ t('Closing balance', 'Salio la kufunga') }}</span></div></div></section>
                <section v-if="x.achievements"><h3>{{ t('Main achievements', 'Mafanikio makuu') }}</h3><p class="words mb-0">{{ x.achievements }}</p></section>

                <section><h3>{{ t('Membership', 'Uanachama') }}</h3><p>{{ t('Active', 'Hai') }} <b>{{ r.members.active }}</b> · {{ t('joined in this period', 'waliojiunga kipindi hiki') }} <b>{{ r.members.joined }}</b> · {{ t('waiting for approval', 'wanaosubiri idhini') }} <b>{{ r.members.pending }}</b></p>
                    <div class="keep mb-4"><h4>{{ t('Members, month by month', 'Wanachama, mwezi kwa mwezi') }}</h4><ColumnChart unit="" :rows="r.members.growth.map((m) => ({ ...month(m), values: [m.total] }))" :series="[{ name: t('Members', 'Wanachama'), color: IN }]" /></div>
                    <div class="row g-4"><div class="col-sm-6 keep"><h4>{{ t('By region', 'Kwa mkoa') }}</h4><BarList :rows="r.members.regions.map((m) => ({ label: m.label || t('Not given', 'Haijajazwa'), value: m.value }))" /></div><div class="col-sm-6 keep"><h4>{{ t('By department', 'Kwa idara') }}</h4><BarList :rows="r.members.departments.map((m) => ({ label: tr(m), value: m.value }))" /></div><div v-if="r.members.centres.length" class="col-sm-6 keep"><h4>{{ t('By partner centre', 'Kwa kituo cha kanisa mshirika') }}</h4><BarList :rows="r.members.centres" /></div></div></section>

                <section><h3>{{ t('Spiritual growth of members', 'Ukuaji wa kiroho wa wanachama') }}</h3><p>{{ t('KDTC does not score anyone’s faith. These are steps people have taken, and the average of private self-checks.', 'KDTC haimpi mtu alama ya imani. Hizi ni hatua ambazo watu wamechukua, na wastani wa tathmini binafsi.') }}</p>
                    <div class="row g-4"><div class="col-sm-6 keep"><h4>{{ t('Steps on the journey', 'Hatua za safari') }}</h4><BarList :rows="Object.entries(STEPS).map(([k, label]) => ({ label: label(), value: r.growth.steps[k], limit: r.growth.members || 1, note: t('of ', 'kati ya ') + r.growth.members }))" /></div>
                        <div class="col-sm-6 keep"><h4>{{ t('Self-check averages, out of 5', 'Wastani wa tathmini, kati ya 5') }}</h4><template v-if="growthRows"><p class="small text-secondary">{{ r.growth.last ? t(`The same ${r.growth.compared} people, first and latest check.`, `Watu ${r.growth.compared} walewale, tathmini ya kwanza na ya mwisho.`) : r.growth.took_part + ' ' + t('people answered', 'wamejibu') }}</p><table class="table"><thead v-if="r.growth.last"><tr><th></th><th class="text-end">{{ t('First', 'Kwanza') }}</th><th class="text-end">{{ t('Latest', 'Mwisho') }}</th><th class="text-end">{{ t('Change', 'Badiliko') }}</th></tr></thead><tbody><tr v-for="g in growthRows" :key="g.name"><td>{{ g.name }}</td><template v-if="r.growth.last"><td class="text-end num">{{ g.then }}</td><td class="text-end num fw-bold">{{ g.now }}</td><td class="text-end num">{{ change(g) }}</td></template><td v-else class="text-end num fw-bold">{{ g.now }}</td></tr></tbody></table></template><p v-else>{{ r.growth.took_part }} {{ t('answered. An average is shown when', 'wamejibu. Wastani unaonyeshwa watu') }} {{ r.growth.least }} {{ t('or more people answer, to protect each person.', 'au zaidi wakijibu, ili kulinda kila mtu.') }}</p></div></div>
                    <h4 class="mt-4">{{ t('Discipleship classes', 'Madarasa ya uanafunzi') }}</h4><table v-if="r.classes.length" class="table"><thead><tr><th>{{ t('Class', 'Darasa') }}</th><th>{{ t('Teacher', 'Mwalimu') }}</th><th class="text-end">{{ t('Students', 'Wanafunzi') }}</th><th class="text-end">{{ t('Completed', 'Wamemaliza') }}</th></tr></thead><tbody><tr v-for="c in r.classes" :key="c.name + c.starts_on"><td>{{ c.name }}</td><td>{{ c.teacher ?? '–' }}</td><td class="text-end">{{ c.students }}</td><td class="text-end">{{ c.completed }}</td></tr></tbody></table><p v-else>{{ t('No classes were recorded.', 'Hakuna madarasa yaliyorekodiwa.') }}</p>
                    <p class="mb-0">{{ t('Testimonies approved', 'Shuhuda zilizokubaliwa') }}: <b>{{ r.community.testimonies }}</b><template v-if="r.community.testimonies"> ({{ Object.entries(r.community.categories).map(([k, v]) => CATEGORIES[k]() + ' ' + v).join(', ') }})</template> · {{ t('prayer requests', 'maombi ya kuombewa') }}: <b>{{ r.community.prayers }}</b>, {{ t('answered', 'yaliyojibiwa') }}: <b>{{ r.community.answered }}</b></p></section>

                <section><h3>{{ t('Activities', 'Shughuli') }}</h3>
                    <h4>{{ t('Weekly discipleship', 'Discipleship ya kila wiki') }}</h4><table v-if="r.activities.weekly.length" class="table"><thead><tr><th>{{ t('Session', 'Kipindi') }}</th><th class="text-end">{{ t('Held', 'Vilivyofanyika') }}</th><th class="text-end">{{ t('Average attendance', 'Wastani wa mahudhurio') }}</th></tr></thead><tbody><tr v-for="w in r.activities.weekly" :key="w.title_sw"><td>{{ tr(w, 'title') }}</td><td class="text-end">{{ w.sessions }}</td><td class="text-end">{{ w.recorded ? w.average : t('not recorded', 'haijarekodiwa') }}</td></tr></tbody></table><p v-else>{{ t('None recorded.', 'Hakuna iliyorekodiwa.') }}</p>
                    <h4>{{ t('Special programmes', 'Programu maalum') }}</h4><div v-for="a in r.activities.special" :key="a.id" class="item"><b>{{ tr(a, 'title') }}</b><div class="small text-secondary">{{ [date(a.starts_on, a.month_only), a.department_id && tr(department(a.department_id)), +reached(a) ? reached(a) + ' ' + t('people came', 'walihudhuria') : ''].filter(Boolean).join(' · ') }}</div><div v-if="tr(a, 'details')">{{ tr(a, 'details') }}</div><p v-if="x.activities?.[a.id]?.note" class="words mb-0"><b>{{ t('Result:', 'Matokeo:') }}</b> {{ x.activities[a.id].note }}</p></div><p v-if="visits" class="mt-2 mb-0">{{ t('People reached through special programmes', 'Watu waliofikiwa kupitia programu maalum') }}: <b>{{ visits.toLocaleString('en-US') }}</b></p><p v-if="!r.activities.special.length" class="mb-0">{{ t('None in this period.', 'Hakuna katika kipindi hiki.') }}</p></section>

                <section><h3>{{ t('Projects', 'Miradi') }}</h3><div v-for="p in r.projects" :key="p.id" class="item"><div class="d-flex flex-wrap justify-content-between gap-2"><b>{{ tr(p) }}</b><span>{{ status(p) }}</span></div><div class="small text-secondary">{{ [NATURES[p.nature](), p.starts_on && t('from ', 'kuanzia ') + date(p.starts_on), p.ends_on && t('to ', 'hadi ') + date(p.ends_on)].filter(Boolean).join(' · ') }}</div><div>{{ t('Spent in this period', 'Imetumika kipindi hiki') }} <b class="num">{{ money(p.spent) }}</b> · {{ t('in total', 'jumla') }} <b class="num">{{ money(p.spent_all) }}</b><template v-if="p.budget"> · {{ t('budget', 'bajeti') }} <span class="num">{{ money(p.budget) }}</span></template></div><div v-if="p.budget" class="track"><i :style="{ width: Math.min(100, (p.spent_all / p.budget) * 100) + '%', background: OUT }"></i></div><p v-if="x.projects?.[p.id]" class="words mb-0"><b>{{ t('Result:', 'Matokeo:') }}</b> {{ x.projects[p.id] }}</p></div><p v-if="!r.projects.length" class="mb-0">{{ t('None in this period.', 'Hakuna katika kipindi hiki.') }}</p></section>

                <section><h3>{{ t('Departments', 'Idara') }}</h3><div v-for="p in r.departments" :key="p.id" class="item"><b>{{ tr(p) }}</b><div class="small text-secondary">{{ [p.leader && t('Leader: ', 'Kiongozi: ') + p.leader, t('people: ', 'watu: ') + p.people, p.tasks && p.tasks + ' ' + t('tasks finished', 'kazi zilizokamilika')].filter(Boolean).join(' · ') }}</div><p v-if="x.departments?.[p.id]" class="words mb-0">{{ x.departments[p.id] }}</p></div></section>

                <section class="new-page"><h3>{{ t('Finances', 'Fedha') }}</h3><StatementBody :s="r.finance" /><p v-if="r.pledges.count" class="mt-3 mb-0">{{ t('Pledges', 'Ahadi') }}: <b>{{ r.pledges.count }}</b>, {{ t('worth', 'zenye thamani ya') }} <b class="num">{{ money(r.pledges.amount) }}</b>; {{ t('paid so far', 'zilizolipwa hadi sasa') }} <b class="num">{{ money(r.pledges.paid) }}</b>.</p><p v-if="r.assets.kinds" class="mt-2 mb-0">{{ t('Property', 'Mali') }}: {{ r.assets.kinds }} {{ t('kinds of items, recorded value', 'aina, thamani iliyorekodiwa') }} <b class="num">{{ money(r.assets.value) }}</b>; {{ r.assets.repair }} {{ t('need repair or are broken.', 'zinahitaji matengenezo au zimeharibika.') }}</p></section>

                <section v-if="x.challenges"><h3>{{ t('Challenges', 'Changamoto') }}</h3><p class="words mb-0">{{ x.challenges }}</p></section>
                <section v-if="x.lessons"><h3>{{ t('What we learned', 'Tuliyojifunza') }}</h3><p class="words mb-0">{{ x.lessons }}</p></section>
                <section v-if="x.plans || r.coming.length"><h3>{{ t('Plans for the next period', 'Mipango ya kipindi kijacho') }}</h3><p v-if="x.plans" class="words">{{ x.plans }}</p><div v-for="a in r.coming" :key="a.title_sw + a.starts_on" class="item"><b>{{ tr(a, 'title') }}</b> · {{ date(a.starts_on, a.month_only) }}<div class="small text-secondary">{{ tr(a, 'details') }}</div></div></section>
                <section v-if="x.thanks"><h3>{{ t('Thanks', 'Shukrani') }}</h3><p class="words mb-0">{{ x.thanks }}</p></section>
                <div class="row signs"><div class="col-6"><span></span>{{ t('Prepared by', 'Imeandaliwa na') }}</div><div class="col-6"><span></span>{{ t('Approved by', 'Imeidhinishwa na') }}</div></div>
            </div>
        </article>
    </div>
</template>

<style scoped>
.report { background: #fffdf7; border: 1px solid var(--bs-border-color); border-radius: .75rem; overflow: hidden; }
.cover { background: var(--k-teal); color: var(--k-cream); padding: clamp(2.2rem, 7vw, 5rem) 1.4rem; text-align: center; border-bottom: 8px solid var(--k-gold); print-color-adjust: exact; -webkit-print-color-adjust: exact; } .cover .org { font-size: 1.25rem; font-weight: 700; margin-top: 1rem; } .cover h2 { font-size: clamp(2.2rem, 7vw, 3.6rem); margin: .8rem 0; }
.inside { padding: clamp(1.1rem, 4vw, 2.6rem); } section { margin-bottom: 2.4rem; } h3 { font-size: 1.65rem; padding-bottom: .4rem; margin-bottom: .9rem; border-bottom: 3px solid var(--k-gold); } h4 { font-size: 1.15rem; margin-bottom: .7rem; }
.item { padding: .7rem 0; border-top: 1px solid var(--bs-border-color); } .item:first-of-type { border-top: 0; } .table { --bs-table-bg: transparent; }
.track { height: 12px; margin: .35rem 0; border-radius: 0 4px 4px 0; background: #ecebdd; overflow: hidden; } .track i { display: block; height: 100%; }
.signs { margin-top: 4rem; } .signs span { display: block; border-top: 1px solid var(--k-deep); margin-bottom: .3rem; max-width: 260px; }
@media print { .report { border: 0; background: #fff; border-radius: 0; } .inside { padding: 0; } .cover { min-height: 228mm; display: flex; flex-direction: column; align-items: center; justify-content: center; break-after: page; } .keep, .item, .signs, tr { break-inside: avoid; } h3, h4 { break-after: avoid; } .new-page { break-before: page; } }
</style>

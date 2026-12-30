<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, ask, store, usePage } from '../store';
import { asQuery, useDates } from '../dates';
import { date, t, tr } from '../i18n';
import { STATUS } from '../labels';
import SearchPick from '../components/SearchPick.vue';
/** Every kind of record in one place: correct it, suspend it, delete it, or put back what was deleted. */
const route = useRoute();
const tab = ref('rows'); const type = ref(route.query.type ?? 'users'); const q = ref(route.query.q ?? ''); const sheet = ref(1);
const dates = useDates(); const all = usePage('records', { types: [], bin: 0 });
const kind = computed(() => all.data.types.find((x) => x.key === type.value));
const page = usePage(() => `records/${type.value}?q=${encodeURIComponent(q.value)}&page=${sheet.value}&${asQuery(dates.value)}`, { rows: [], total: 0, pages: 1, choices: {} });
const bin = usePage(() => (tab.value === 'bin' ? 'records-bin' : null), { rows: [] });
const past = ref(''); const history = usePage(() => (tab.value === 'history' ? `records-history?q=${encodeURIComponent(past.value)}&${asQuery(dates.value)}` : null), { rows: [] });
watch(dates, () => { sheet.value = 1; page.reload(); history.reload(); });
let wait; const soon = (f) => { clearTimeout(wait); wait = setTimeout(f, 300); };
watch(type, () => { q.value = ''; sheet.value = 1; page.data.rows = []; page.reload(); }); watch(q, () => { sheet.value = 1; soon(page.reload); }); watch(sheet, () => { page.reload(); scrollTo(0, 0); }); watch(past, () => soon(history.reload)); watch(tab, () => { bin.reload(); history.reload(); });
const show = (v) => (v === null || v === '' ? null : STATUS[v] ? STATUS[v][1]() : /^\d{4}-\d{2}-\d{2}/.test(v) ? date(String(v).slice(0, 10)) : /^\d{4,}$/.test(v) && Number(v) > 2100 ? Number(v).toLocaleString('en-US') : v);
const sub = (r) => r.sub.map(show).filter(Boolean).join(' · ');
const refresh = () => Promise.all([page.reload(), all.reload()]);

// What is open: { row, does: 'edit' | 'off' | 'on' | 'delete' }
const open = ref(null); const form = reactive({ values: {}, reason: '' }); const errors = ref({}); const problem = ref('');
const start = (row, does) => { open.value = { row, does }; form.values = { ...row.values }; form.reason = ''; errors.value = {}; problem.value = ''; };
const TITLES = { edit: () => t('Correct: ', 'Hariri: '), off: () => t('Suspend: ', 'Simamisha: '), on: () => t('Activate: ', 'Washa: '), delete: () => t('Delete: ', 'Futa: ') };
const go = async () => {
    const { row, does } = open.value; const url = `records/${type.value}/${row.id}`; const reason = form.reason || null; errors.value = {}; problem.value = '';
    try {
        if (does === 'edit') await api('PUT', url, { values: Object.fromEntries(Object.entries(form.values).map(([k, v]) => [k, v === '' ? null : v])), reason });
        else if (does === 'delete') await api('DELETE', url, { reason });
        else await api('POST', `${url}/switch`, { on: does === 'on', reason });
        open.value = null; await refresh();
    } catch (e) { errors.value = e.errors ?? {}; problem.value = e.message; }
};
const wrong = (name) => [errors.value[name]].flat()[0];
const back = async (b) => { try { await api('POST', `records-bin/${b.id}`); await Promise.all([bin.reload(), refresh()]); } catch (e) { store.toast = e.message; setTimeout(() => { store.toast = ''; }, 6000); } };
const forget = async (b) => { if (await ask(t(`Delete "${b.title}" for ever? This cannot be undone.`, `Uifute kabisa "${b.title}"? Haiwezi kurudishwa tena.`))) { await api('DELETE', `records-bin/${b.id}`); await Promise.all([bin.reload(), all.reload()]); } };
const changes = (a) => Object.entries(a.details ?? {}).filter(([k]) => k !== 'reason');
const TABS = computed(() => [['rows', t('Records', 'Rekodi')], ['bin', t('Bin', 'Kapu') + (all.data.bin ? ` (${all.data.bin})` : '')], ['history', t('History of changes', 'Historia ya mabadiliko')]]);
</script>

<template>
    <div class="d-grid gap-4"><div><h1 class="mb-1">{{ t('All records', 'Rekodi zote') }}</h1><p class="mb-0">{{ t('Correct, suspend or delete any record. What you delete can be put back within 30 days.', 'Hariri, simamisha au futa rekodi yoyote. Utakachofuta unaweza kukirudisha ndani ya siku 30.') }}</p></div>
        <div class="d-flex flex-wrap gap-2"><button v-for="[k, l] in TABS" :key="k" class="btn" :class="tab === k ? 'btn-dark' : 'btn-outline-primary'" :aria-pressed="tab === k" @click="tab = k">{{ l }}</button></div>

        <DateRange v-if="tab !== 'bin'" v-model="dates" :label="tab === 'rows' ? t('Date it was recorded', 'Tarehe iliyorekodiwa') : t('Dates', 'Tarehe')" />
        <template v-if="tab === 'rows'"><div class="kind-of"><label class="form-label" for="rc-t">{{ t('Kind of record', 'Aina ya rekodi') }}</label><SearchPick id="rc-t" v-model="type" :options="all.data.types.map((x) => ({ value: x.key, label: t(x.en, x.sw), note: x.count }))" :find="t('Search for a kind of record', 'Tafuta aina ya rekodi')" /></div>
            <p v-if="page.problem || all.problem" class="text-danger mb-0">{{ page.problem || all.problem }}</p>
            <div v-if="kind" class="card"><div class="card-body"><div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"><span class="text-secondary">{{ t(`${page.data.total} records`, `Rekodi ${page.data.total}`) }}</span><input v-if="q || page.data.total > 5" id="rc-q" v-model="q" type="search" class="form-control inside" maxlength="100" :aria-label="t(`Search in ${kind.en}`, `Tafuta kwenye ${kind.sw}`)" :placeholder="t(`Search in ${kind.en}`, `Tafuta kwenye ${kind.sw}`)"></div>
                <div v-for="r in page.data.rows" :key="r.id" class="record" :class="{ off: r.on === false }"><div><b>{{ r.title }}</b> <span v-if="r.on === false" class="badge b-no">{{ t('Suspended', 'Imesimamishwa') }}</span><div class="small text-secondary">{{ sub(r) }}</div></div><div class="acts"><button v-if="kind.fields.length" class="btn btn-sm btn-outline-primary" @click="start(r, 'edit')">{{ t('Correct', 'Hariri') }}</button><button v-if="r.on !== null" class="btn btn-sm btn-outline-primary" @click="start(r, r.on ? 'off' : 'on')">{{ r.on ? t('Suspend', 'Simamisha') : t('Activate', 'Washa') }}</button><button class="btn btn-sm btn-outline-danger" @click="start(r, 'delete')">{{ t('Delete', 'Futa') }}</button></div></div>
                <p v-if="page.ready && !page.data.rows.length" class="mb-0">{{ t('Nothing found.', 'Hakuna kilichopatikana.') }}</p>
                <div v-if="page.data.pages > 1" class="d-flex align-items-center gap-3 mt-3"><button class="btn btn-sm btn-outline-primary" :disabled="sheet < 2" @click="sheet -= 1">{{ t('Before', 'Nyuma') }}</button><span>{{ sheet }} / {{ page.data.pages }}</span><button class="btn btn-sm btn-outline-primary" :disabled="sheet >= page.data.pages" @click="sheet += 1">{{ t('Next', 'Mbele') }}</button></div></div></div></template>

        <div v-else-if="tab === 'bin'" class="card"><div class="card-body"><div v-for="b in bin.data.rows" :key="b.id" class="record"><div><b>{{ b.title }}</b><div class="small text-secondary">{{ [tr(b, 'type'), b.others && t(`with ${b.others} related records`, `pamoja na rekodi ${b.others} zinazohusiana`), t(`deleted ${date(b.day)} by ${b.deleted_by}`, `ilifutwa ${date(b.day)} na ${b.deleted_by}`), t('kept until ', 'inatunzwa hadi ') + date(b.until)].filter(Boolean).join(' · ') }}</div><div v-if="b.reason" class="small">{{ t('Reason: ', 'Sababu: ') + b.reason }}</div></div><div class="acts"><button class="btn btn-sm btn-primary" :disabled="store.busy" @click="back(b)">{{ t('Put back', 'Rudisha') }}</button><button class="btn btn-sm btn-outline-danger" :disabled="store.busy" @click="forget(b)">{{ t('Delete for ever', 'Futa kabisa') }}</button></div></div><p v-if="bin.ready && !bin.data.rows.length" class="mb-0">{{ t('The bin is empty.', 'Kapu ni tupu.') }}</p></div></div>

        <template v-else><input v-model="past" type="search" class="form-control" :placeholder="t('Search the history', 'Tafuta kwenye historia')" :aria-label="t('Search the history', 'Tafuta kwenye historia')"><div class="card"><div class="card-body"><p class="text-secondary">{{ t('Who changed what, and when. This cannot be corrected or deleted by anyone.', 'Nani alibadili nini, na lini. Hakuna anayeweza kuihariri wala kuifuta.') }}</p><div v-for="a in history.data.rows" :key="a.id" class="record"><div><b>{{ a.action }}</b> {{ a.subject }}<div class="small text-secondary">{{ a.by ?? t('Someone who left', 'Aliyeondoka') }} · {{ date(a.at.slice(0, 10)) }}, {{ a.at.slice(11) }}</div><div v-for="[k, v] in changes(a)" :key="k" class="small"><i>{{ k }}</i>: {{ v[0] ?? '–' }} → <b>{{ v[1] ?? '–' }}</b></div><div v-if="a.details?.reason" class="small">{{ t('Reason: ', 'Sababu: ') + a.details.reason }}</div></div></div></div></div></template>

        <AppModal v-if="open" :title="TITLES[open.does]() + open.row.title" @close="open = null"><form class="d-grid gap-3" @submit.prevent="go">
            <template v-if="open.does === 'edit'"><div v-for="f in kind.fields" :key="f.name"><label class="form-label" :for="'rc-' + f.name">{{ t(f.en, f.sw) }}</label>
                <textarea v-if="f.kind === 'area'" :id="'rc-' + f.name" v-model="form.values[f.name]" class="form-control" rows="4" maxlength="12000" :required="f.need"></textarea>
                <select v-else-if="f.kind === 'ref'" :id="'rc-' + f.name" v-model="form.values[f.name]" class="form-select" :required="f.need"><option v-if="!f.need" :value="null">–</option><option v-for="c in page.data.choices[f.from]" :key="c.id" :value="c.id">{{ c.name ?? tr(c) }}</option></select>
                <input v-else :id="'rc-' + f.name" v-model="form.values[f.name]" :type="{ number: 'number', date: 'date', time: 'time' }[f.kind] ?? 'text'" class="form-control" :class="{ 'is-invalid': wrong('values.' + f.name) || (f.name === 'phone' && wrong('phone')) }" :required="f.need"><div v-if="wrong('values.' + f.name) || (f.name === 'phone' && wrong('phone'))" class="invalid-feedback d-block">{{ wrong('values.' + f.name) || wrong('phone') }}</div></div></template>
            <p v-else-if="open.does === 'off'" class="mb-0">{{ type === 'users' ? t('They cannot log in until you activate them again. Nothing is deleted.', 'Hataweza kuingia hadi umwashe tena. Hakuna kinachofutwa.') : t('It is hidden or stops working until you activate it again. Nothing is deleted.', 'Itafichwa au kuacha kufanya kazi hadi uiwashe tena. Hakuna kinachofutwa.') }}</p>
            <p v-else-if="open.does === 'on'" class="mb-0">{{ t('It will be seen and used again.', 'Itaonekana na kutumika tena.') }}</p>
            <p v-else class="mb-0"><b v-if="sub(open.row)" class="d-block mb-2">{{ sub(open.row) }}</b>{{ t('It goes to the bin with everything that belongs to it, and leaves all screens and reports. You can put it back within 30 days; after that it is gone for ever.', 'Itaingia kwenye kapu pamoja na vyote vilivyo chini yake, na itatoka kwenye kurasa na ripoti zote. Unaweza kuirudisha ndani ya siku 30; baada ya hapo inafutika kabisa.') }}</p>
            <div><label class="form-label" for="rc-why">{{ t('Reason', 'Sababu') }}<span v-if="!kind.reason" class="fw-normal text-secondary"> {{ t('(optional)', '(si lazima)') }}</span></label><input id="rc-why" v-model="form.reason" class="form-control" maxlength="300" :required="kind.reason"></div>
            <p v-if="problem" class="text-danger mb-0" role="alert">{{ problem }}</p><div class="d-flex gap-2"><button class="btn" :class="open.does === 'delete' ? 'btn-danger' : 'btn-primary'" :disabled="store.busy">{{ { edit: t('Save', 'Hifadhi'), off: t('Suspend', 'Simamisha'), on: t('Activate', 'Washa'), delete: t('Delete', 'Futa') }[open.does] }}</button><button type="button" class="btn btn-outline-primary" @click="open = null">{{ t('Cancel', 'Ghairi') }}</button></div></form></AppModal>
    </div>
</template>

<style scoped>
.kind-of { max-width: 560px; } .inside { flex: 0 1 340px; }
.record { display: grid; gap: .6rem; padding: .85rem 0; border-top: 1px solid var(--bs-border-color); overflow-wrap: anywhere; } .acts { display: flex; flex-wrap: wrap; gap: .5rem; } .off b { opacity: .65; } i { font-style: normal; color: var(--bs-secondary-color); } @media (min-width: 768px) { .record { grid-template-columns: minmax(0, 1fr) auto; align-items: center; } }
</style>

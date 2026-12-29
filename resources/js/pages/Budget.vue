<script setup>
import { computed, ref, watch } from 'vue';
import { act, ask, can, department, store, useForm, usePage } from '../store';
import { date, money, t, today, tr } from '../i18n';
import { OUT } from '../charts';
import { src } from '../source';
import KpiBox from '../components/KpiBox.vue';
import SeeNumber from '../components/SeeNumber.vue';
/**
 * The budget of KDTC, from either side: departments write what they need, or the main amount is shared among them.
 * Both meet in one place: "asked" beside "given".
 */
const now = +today().slice(0, 4);
const year = ref(now);
const page = usePage(() => `budgets?year=${year.value}`, { rows: [] });
watch(year, () => page.reload());
const d = computed(() => page.data);
const n = (x) => Math.round(x).toLocaleString('en-US');
const sum = (k) => d.value.rows.reduce((s, r) => s + r[k], 0);
const asked = (r) => (r.status === 'sent' ? r.asked : 0);
const askedAll = computed(() => d.value.rows.reduce((s, r) => s + asked(r), 0));
const given = computed(() => sum('budget')); const main = computed(() => d.value.total ?? given.value);
const share = (x, of) => (of ? Math.round((x / of) * 100) : 0);
const spent = (id) => src('spent', id ? { department: id } : { departments: 'all' }, `${year.value}-01-01`, `${year.value}-12-31`);
const after = async (promise) => { if (await promise) { page.reload(); return true; } return false; };
const STATUS = { draft: () => [t('Still writing', 'Inaandikwa'), 'b-plain'], sent: () => [t('Sent', 'Imetumwa'), 'b-ok'], returned: () => [t('Sent back', 'Imerudishwa'), 'b-wait'] };

// ---- what a department needs
const opened = ref(null); const writing = ref(null); const plan = useForm({ lines: [] });
const blank = () => ({ name: '', quantity: 1, price: null });
const write = (r) => { plan.reset({ year: year.value, department_id: r.department_id, send: false, lines: r.lines.length ? r.lines.map((l) => ({ ...l })) : [blank()] }); writing.value = r; };
const lastYear = () => { plan.data.lines = writing.value.lines_before.map((l) => ({ ...l })); };
const worth = (l) => (Number(l.quantity) || 0) * (Number(l.price) || 0);
const planned = computed(() => (plan.data.lines ?? []).reduce((s, l) => s + worth(l), 0));
const wrong = computed(() => plan.problem || Object.values(plan.errors)[0]);
const savePlan = async (send) => { plan.data.send = send; if (await plan.send('PUT', 'budgets/plan')) { writing.value = null; page.reload(); } };
const returning = ref(null); const back = useForm({ reason: '' });
const giveBack = async () => { back.data = { ...back.data, year: year.value, department_id: returning.value.department_id }; if (await back.send('POST', 'budgets/return')) { returning.value = null; page.reload(); } };

// ---- sharing the main amount
const sharing = ref(false); const f = useForm({ total: null, given: [] });
const startShare = () => { f.reset({ year: year.value, total: d.value.total, given: d.value.rows.map((r) => ({ department_id: r.department_id, amount: r.budget || null })) }); sharing.value = true; };
const row = (id) => d.value.rows.find((r) => r.department_id === id);
const out = computed(() => (f.data.given ?? []).reduce((s, g) => s + (Number(g.amount) || 0), 0));
const room = computed(() => (f.data.total ? f.data.total - out.value : null));
const fill = (amount) => { f.data.given.forEach((g) => { g.amount = amount(row(g.department_id)) || null; }); };
const floor = (x) => Math.floor(x / 1000) * 1000;   // whole thousands; the rest stays as not yet shared
const ways = computed(() => [
    askedAll.value && [t('As they asked', 'Kama walivyoomba'), () => fill(asked)],
    f.data.total && askedAll.value && [t('In proportion to what they asked', 'Kwa uwiano wa walivyoomba'), () => fill((r) => floor((asked(r) / askedAll.value) * f.data.total))],
    f.data.total && [t('Equally', 'Sawa kwa wote'), () => fill(() => floor(f.data.total / d.value.rows.length))],
    sum('before') && [t('Like last year', 'Kama mwaka jana'), () => fill((r) => r.before)],
].filter(Boolean));
const saveShare = async () => { f.data.given.forEach((g) => { g.amount = Number(g.amount) || 0; }); f.data.total = Number(f.data.total) || null; if (await f.send('PUT', 'budgets')) { sharing.value = false; page.reload(); } };
const approve = async (yes) => {
    const rest = main.value - given.value;
    if (await ask(yes ? t(`Approve the ${year.value} budget of ${money(main.value)}? ${rest > 0 ? `${money(rest)} is not given to any department. ` : ''}Each department is told its amount, and nothing can be changed until you open it again.`, `Uidhinishe bajeti ya ${year.value} ya ${money(main.value)}? ${rest > 0 ? `${money(rest)} haijapewa idara yoyote. ` : ''}Kila idara itajulishwa kiasi chake, na hakuna kitakachobadilika hadi uifungue tena.`)
        : t(`Open the ${year.value} budget again, so that it can be changed?`, `Uifungue tena bajeti ya ${year.value} ili ibadilishwe?`))) after(act('POST', 'budgets/approve', { year: year.value, approve: yes }));
};
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h1 class="mb-0">{{ can.seeFinance ? t('KDTC budget', 'Bajeti ya KDTC') : t('Budget of my department', 'Bajeti ya idara yangu') }}</h1><select v-model="year" class="form-select w-auto" :aria-label="t('Year', 'Mwaka')"><option v-for="y in [now - 1, now, now + 1]" :key="y" :value="y">{{ y }}</option></select></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <section v-if="page.ready && can.seeFinance" class="card"><div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2"><div><div class="text-secondary">{{ d.total ? t('Main budget ', 'Bajeti kuu ') : t('Sum of the departments ', 'Jumla ya idara ') }}{{ year }}</div><div class="big num">{{ money(main) }}</div></div><span class="badge" :class="d.approved_on ? 'b-ok' : 'b-wait'">{{ d.approved_on ? t(`Approved ${date(d.approved_on)}`, `Imeidhinishwa ${date(d.approved_on)}`) : t('Being prepared', 'Inaandaliwa') }}</span></div>
            <template v-if="main"><div class="bar" role="img" :aria-label="t(`${share(given, main)}% given to departments`, `${share(given, main)}% imepewa idara`)"><i :style="{ width: Math.min(100, share(given, main)) + '%' }"></i></div>
                <div class="d-flex flex-wrap justify-content-between gap-2"><span>{{ t('Given to departments: ', 'Zimepewa idara: ') }}<b class="num">{{ money(given) }}</b></span><span>{{ t('Not yet shared: ', 'Bado haijagawiwa: ') }}<b class="num">{{ money(main - given) }}</b></span></div></template>
            <div v-else class="ways"><p>{{ t('There is no budget for this year yet. Begin from the side that suits you:', 'Bado hakuna bajeti ya mwaka huu. Anza na upande unaokufaa:') }}</p><ol><li><b>{{ t('From the departments.', 'Kutoka kwenye idara.') }}</b> {{ t('Each department writes the items it needs and sends them. Their sum becomes the KDTC budget.', 'Kila idara inaandika vitu inavyohitaji na kutuma. Jumla yake inakuwa bajeti ya KDTC.') }}</li><li><b>{{ t('From the main amount.', 'Kutoka kwenye kiasi kikuu.') }}</b> {{ t('Write the amount for the whole of KDTC, then share it among the departments.', 'Andika kiasi cha KDTC nzima, kisha ukigawe kwa idara.') }}</li></ol></div>
            <div class="d-flex flex-wrap gap-2 mt-3"><button v-if="d.may_share && !d.approved_on" class="btn" :class="given ? 'btn-outline-primary' : 'btn-primary'" @click="startShare">{{ given || d.total ? t('Change the shares', 'Badili mgawanyo') : t('Set and share the budget', 'Weka na ugawe bajeti') }}</button><button v-if="d.may_approve && !d.approved_on && given" class="btn btn-primary" :disabled="store.busy" @click="approve(true)">{{ t('Approve the budget', 'Idhinisha bajeti') }}</button><button v-if="d.may_approve && d.approved_on" class="btn btn-outline-primary" :disabled="store.busy" @click="approve(false)">{{ t('Open it again', 'Ifungue tena') }}</button><a v-if="given || askedAll" class="btn btn-outline-primary" :href="`/export/budget.csv?year=${year}`">{{ t('Download for Excel', 'Pakua kwa Excel') }}</a></div>
        </div></section>

        <div v-if="page.ready && can.seeFinance" class="kpis"><div><b class="num">{{ money(askedAll) }}</b><span>{{ t('Asked by departments', 'Zilizoombwa na idara') }}</span></div><KpiBox :value="money(sum('spent'))" :label="t('Spent', 'Imetumika')" :src="spent()" /><div><b class="num">{{ money(d.received) }}</b><span>{{ t('Received in ', 'Zilizopokelewa ') }}{{ year }}</span></div><div><b class="num">{{ money(d.received_before) }}</b><span>{{ t('Received in ', 'Zilizopokelewa ') }}{{ year - 1 }}</span></div></div>

        <div class="card"><div class="card-body"><h2 v-if="can.seeFinance" class="card-title mb-1">{{ t('Departments', 'Idara') }}</h2>
            <p v-if="page.ready && !d.rows.length" class="mb-0">{{ t('You are not in a department yet.', 'Bado hauko kwenye idara.') }}</p>
            <article v-for="r in d.rows" :key="r.department_id" class="dept">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><b class="fs-5">{{ tr(department(r.department_id)) }}</b><span v-if="r.status" class="badge" :class="STATUS[r.status]()[1]">{{ STATUS[r.status]()[0] }}</span></div>
                <dl><div><dt>{{ t('Asked', 'Iliyoomba') }}</dt><dd class="num">{{ r.asked ? n(r.asked) : '–' }}</dd></div><div><dt>{{ t('Given', 'Iliyopewa') }}</dt><dd class="num">{{ r.budget ? n(r.budget) : '–' }}<small v-if="can.seeFinance && r.budget"> {{ share(r.budget, main) }}%</small></dd></div><div><dt>{{ t('Spent', 'Imetumika') }}</dt><dd class="num"><SeeNumber :value="n(r.spent)" :src="r.spent ? spent(r.department_id) : null" :title="tr(department(r.department_id))" /></dd></div><div><dt>{{ t('Left', 'Imebaki') }}</dt><dd class="num" :class="{ bad: r.budget && r.spent > r.budget }">{{ r.budget ? n(r.budget - r.spent) : '–' }}</dd></div></dl>
                <div v-if="r.budget" class="progress"><div class="progress-bar" :style="{ width: Math.min(100, share(r.spent, r.budget)) + '%', background: OUT }"></div></div>
                <p v-if="r.coming" class="small text-secondary mb-0 mt-1">{{ t('Approved and waiting to be paid: ', 'Imeidhinishwa, inasubiri kulipwa: ') + money(r.coming) }}</p>
                <p v-if="r.reason && r.status !== 'sent'" class="note mb-0 mt-2"><b>{{ t('Sent back: ', 'Imerudishwa: ') }}</b>{{ r.reason }}</p>
                <div class="d-flex flex-wrap gap-2 mt-2"><button v-if="r.lines.length" class="btn btn-sm btn-outline-primary" :aria-expanded="opened === r.department_id" @click="opened = opened === r.department_id ? null : r.department_id">{{ opened === r.department_id ? t('Hide the items', 'Ficha orodha') : t(`See the items (${r.lines.length})`, `Ona orodha (${r.lines.length})`) }}</button><button v-if="r.can_write" class="btn btn-sm" :class="r.lines.length || can.seeFinance ? 'btn-outline-primary' : 'btn-primary'" @click="write(r)">{{ r.lines.length ? t('Edit the items', 'Hariri orodha') : t('Write what it needs', 'Andika mahitaji') }}</button><button v-if="d.may_share && !d.approved_on && r.status === 'sent'" class="btn btn-sm btn-outline-danger" @click="back.reset(); returning = r">{{ t('Send back', 'Rudisha') }}</button></div>
                <div v-if="opened === r.department_id" class="items"><div v-for="(l, i) in r.lines" :key="i"><span>{{ l.name }}<small v-if="l.quantity > 1"> {{ n(l.quantity) }} × {{ n(l.price) }}</small></span><b class="num">{{ n(l.quantity * l.price) }}</b></div><div class="end"><span>{{ t('Total', 'Jumla') }}<small v-if="r.by"> {{ t('written by ', 'imeandikwa na ') + r.by }}</small></span><b class="num">{{ n(r.asked) }}</b></div></div>
            </article></div></div>
        <p v-if="can.seeFinance" class="small text-secondary mb-0">{{ t('A project keeps its own budget on the Projects page, because it may last more than a year. What a department spends on a project counts in the department’s budget too.', 'Mradi una bajeti yake kwenye ukurasa wa Miradi, kwa kuwa unaweza kuchukua zaidi ya mwaka. Idara inachotumia kwenye mradi kinahesabiwa pia kwenye bajeti ya idara.') }}</p>

        <AppModal v-if="writing" wide :title="tr(department(writing.department_id)) + ' ' + year" @close="writing = null"><form @submit.prevent="savePlan(true)">
            <p>{{ t('Write each thing the department needs this year, how many, and the price of one.', 'Andika kila kitu idara inachohitaji mwaka huu, idadi yake, na bei ya kimoja.') }}</p>
            <button v-if="writing.lines_before.length" type="button" class="btn btn-sm btn-outline-primary mb-3" @click="lastYear">{{ t('Start from last year’s items', 'Anza na orodha ya mwaka jana') }}</button>
            <fieldset v-for="(l, i) in plan.data.lines" :key="i" class="line"><legend class="visually-hidden">{{ t('Item ', 'Kitu cha ') + (i + 1) }}</legend>
                <label class="what">{{ t('Item', 'Kitu') }}<input v-model="l.name" class="form-control" maxlength="160" required></label><label class="many">{{ t('How many', 'Idadi') }}<input v-model="l.quantity" type="number" inputmode="numeric" min="1" step="1" class="form-control" required></label><label class="each">{{ t('Price of one', 'Bei ya kimoja') }}<input v-model="l.price" type="number" inputmode="numeric" min="1" step="1" class="form-control" required></label>
                <div class="worth"><b class="num">{{ n(worth(l)) }}</b><button type="button" class="btn btn-sm btn-link text-danger" :disabled="plan.data.lines.length === 1" @click="plan.data.lines.splice(i, 1)">{{ t('Remove', 'Ondoa') }}</button></div></fieldset>
            <button type="button" class="btn btn-outline-primary" :disabled="plan.data.lines.length >= 60" @click="plan.data.lines.push(blank())">+ {{ t('Add an item', 'Ongeza kitu') }}</button>
            <div class="foot"><div>{{ t('Total', 'Jumla') }} <b class="num fs-4">{{ money(planned) }}</b></div><p v-if="wrong" class="text-danger mb-0" role="alert">{{ wrong }}</p><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="plan.sending">{{ t('Send', 'Tuma') }}</button><button type="button" class="btn btn-outline-primary" :disabled="plan.sending" @click="savePlan(false)">{{ t('Save and finish later', 'Hifadhi, nitamalizia baadaye') }}</button></div></div></form></AppModal>

        <AppModal v-if="sharing" wide :title="t('Share the budget of ', 'Gawa bajeti ya ') + year" @close="sharing = false"><form @submit.prevent="saveShare">
            <FormField name="total" type="number" inputmode="numeric" min="0" step="1" :form="f" :label="t('Main budget of KDTC (TZS)', 'Bajeti kuu ya KDTC (TZS)')" :hint="t('Leave it empty to use the sum of the departments. ', 'Ukiacha wazi, itatumika jumla ya idara. ') + t(`Received in ${year - 1}: `, `Zilizopokelewa ${year - 1}: `) + money(d.received_before) + '.'" />
            <div v-if="ways.length" class="my-3"><div class="mb-1">{{ t('Fill the amounts for me:', 'Nijazie viasi:') }}</div><div class="d-flex flex-wrap gap-2"><button v-for="[label, go] in ways" :key="label" type="button" class="btn btn-sm btn-outline-primary" @click="go">{{ label }}</button></div></div>
            <div v-for="g in f.data.given" :key="g.department_id" class="give"><label :for="'g' + g.department_id"><b>{{ tr(department(g.department_id)) }}</b><small>{{ asked(row(g.department_id)) ? t('asked ', 'imeomba ') + n(row(g.department_id).asked) : t('has not sent its budget', 'haijatuma bajeti') }}</small></label><input :id="'g' + g.department_id" v-model="g.amount" type="number" inputmode="numeric" min="0" step="1" class="form-control num" placeholder="0"><span class="num">{{ share(Number(g.amount) || 0, f.data.total || out) }}%</span></div>
            <div class="foot"><div>{{ t('Shared out: ', 'Zilizogawiwa: ') }}<b class="num">{{ money(out) }}</b></div><div v-if="room !== null" :class="{ bad: room < 0 }">{{ room < 0 ? t('Too much by: ', 'Imezidi kwa: ') : t('Not yet shared: ', 'Bado haijagawiwa: ') }}<b class="num">{{ money(Math.abs(room)) }}</b></div><p v-if="f.problem" class="text-danger mb-0" role="alert">{{ f.problem }}</p><button class="btn btn-primary justify-self-start" :disabled="f.sending || (room !== null && room < 0)">{{ t('Save', 'Hifadhi') }}</button></div></form></AppModal>

        <AppModal v-if="returning" :title="t('Send back to ', 'Rudisha kwa ') + tr(department(returning.department_id))" @close="returning = null"><form class="d-grid gap-3" @submit.prevent="giveBack"><FormField name="reason" type="textarea" :form="back" :label="t('What should they change?', 'Wabadilishe nini?')" maxlength="300" required /><p v-if="back.problem" class="text-danger mb-0">{{ back.problem }}</p><button class="btn btn-primary" :disabled="back.sending">{{ t('Send back', 'Rudisha') }}</button></form></AppModal>
    </div>
</template>

<style scoped>
.big { font-size: clamp(1.7rem, 7vw, 2.4rem); font-weight: 900; line-height: 1.15; color: var(--t-deep); } .bar { height: 14px; border-radius: 7px; background: var(--c-soft); overflow: hidden; margin: .8rem 0 .5rem; } .bar i { display: block; height: 100%; background: var(--k-act); }
.ways { margin-top: .75rem; } .ways ol { padding-left: 1.2rem; margin: 0; display: grid; gap: .5rem; } .bad { color: var(--t-bad); font-weight: 700; }
.dept { border-top: 1px solid var(--c-line); padding: 1rem 0; } .dept dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem 1rem; margin: .5rem 0; } .dept dt { font-weight: 400; color: var(--t-dim); font-size: .95rem; } .dept dd { margin: 0; font-weight: 800; font-size: 1.1rem; } .dept dd small, .items small { margin-left: .4rem; } .dept:first-of-type { border-top: 0; } .dept dd small { font-weight: 400; color: var(--t-dim); }
.note { background: var(--c-note); border-radius: .5rem; padding: .6rem .8rem; }
.items { margin-top: .75rem; background: var(--c-soft); border-radius: .6rem; padding: .4rem .9rem; } .items > div { display: flex; justify-content: space-between; gap: 1rem; padding: .45rem 0; } .items > div + div { border-top: 1px solid var(--c-line); } .items span { min-width: 0; overflow-wrap: anywhere; } .items small { color: var(--t-dim); } .items .end { font-weight: 800; }
.line { display: grid; grid-template-columns: 5.5rem minmax(0, 1fr); gap: .5rem .75rem; padding: .8rem 0; border-top: 1px solid var(--c-line); } .line .what, .worth { grid-column: 1 / -1; } .line label { display: block; } .worth { display: flex; justify-content: space-between; align-items: center; }
.give { display: grid; grid-template-columns: minmax(0, 1fr) 3rem; gap: .3rem .6rem; align-items: center; padding: .7rem 0; border-top: 1px solid var(--c-line); } .give label { grid-column: 1 / -1; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 .75rem; } .give small { color: var(--t-dim); } .give > span { text-align: right; }
.foot { position: sticky; bottom: -1rem; display: grid; gap: .5rem; margin-top: 1rem; padding: .9rem 0 1rem; border-top: 2px solid var(--c-line); background: var(--bs-modal-bg, var(--c-card)); } .foot > .btn { justify-self: start; }
@media (min-width: 700px) { .dept dl { grid-template-columns: repeat(4, minmax(0, 1fr)); } .line { grid-template-columns: minmax(0, 1fr) 6rem 10rem 11rem; align-items: end; } .line .what, .worth { grid-column: auto; } .worth { padding-bottom: .4rem; } .give { grid-template-columns: minmax(0, 1fr) 12rem 3.2rem; } .give label { grid-column: auto; } }
</style>

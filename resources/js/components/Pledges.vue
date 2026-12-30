<script setup>
import Reach from './Reach.vue';
import { computed, ref, watch } from 'vue';
import { act, ask, fund, store, useForm, usePage } from '../store';
import { inside, useDates } from '../dates';
import { date, money, t, today, tr } from '../i18n';
import { IN } from '../charts';
import Icon from './Icon.vue';
import ContributionForm from './ContributionForm.vue';
const props = defineProps({ all: Boolean });
const page = usePage(props.all ? 'pledges?all=1' : 'pledges', []);
const open = ref(false);
const funds = store.state.funds.filter((f) => f.is_open);
const form = useForm({ fund_id: (funds.find((f) => f.is_campaign) ?? funds[0])?.id, amount: '', due_on: '' });
const send = async () => { if (await form.send('POST', 'pledges')) { open.value = false; page.reload(); } };
const cancel = async (p) => { if (await ask(t('Cancel this pledge?', 'Uondoe ahadi hii?'))) { await act('DELETE', `pledges/${p.id}`); page.reload(); } };
const sum = (k) => shown.value.reduce((s, p) => s + p[k], 0);
const late = (p) => p.paid < p.amount && p.due_on < today();
// A kind reminder, ready to send on WhatsApp; the treasurer can change it first.
const wa = (p) => { const left = money(p.amount - p.paid - p.waiting); const f = tr(fund(p.fund_id)); return t(`Shalom ${p.name}. Thank you for your pledge to KDTC for ${f}. Its date was ${date(p.due_on)}, and ${left} remains. When do you hope to complete it? God bless you.`, `Shalom ${p.name}. Asante kwa ahadi yako kwa KDTC kwa ajili ya ${f}. Tarehe yake ilikuwa ${date(p.due_on)}, na imebaki ${left}. Unatarajia kuikamilisha lini? Mungu akubariki.`); };
const dates = useDates(); const shown = computed(() => page.data.filter((p) => inside(dates.value, p.due_on)));
const paying = ref(null); const payments = (p) => store.state.my_contributions.filter((c) => c.pledge_id === p.id);
// A payment that is sent, confirmed or removed changes the figures here.
watch(() => [store.state.my_contributions, store.state.pending_contributions].map((l) => l?.map((c) => c.id + c.status).join()).join('|'), page.reload);
</script>

<template>
    <div class="card"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><h2 class="card-title mb-0">{{ all ? t('Pledges', 'Ahadi') : t('My pledges', 'Ahadi zangu') }}</h2><button v-if="!all" class="btn btn-sm btn-primary" @click="form.reset(); open = true">{{ t('Make a pledge', 'Weka ahadi') }}</button></div>
        <DateRange v-if="all && page.data.length" v-model="dates" class="mb-3" :label="t('To be paid by', 'Tarehe ya kukamilisha')" />
        <p v-if="all && shown.length">{{ t('Pledged', 'Zilizoahidiwa') }} <b class="num">{{ money(sum('amount')) }}</b> · {{ t('paid', 'zimelipwa') }} <b class="num">{{ money(sum('paid')) }}</b> · {{ t('remaining', 'zimebaki') }} <b class="num">{{ money(sum('amount') - sum('paid')) }}</b></p>
        <div v-for="p in shown" :key="p.id" class="pledge"><div class="top"><div class="who"><b>{{ all ? p.name : tr(fund(p.fund_id)) }}</b><div class="small text-secondary"><template v-if="all">{{ tr(fund(p.fund_id)) }} · </template>{{ t('by', 'hadi') }} {{ date(p.due_on) }}</div></div><span class="num"><b>{{ money(p.paid) }}</b> / {{ p.amount.toLocaleString('en-US') }}</span><span v-if="p.paid >= p.amount" class="badge b-ok">{{ t('Fulfilled', 'Imekamilika') }}</span><span v-else-if="late(p)" class="badge b-no">{{ t('Past its date', 'Tarehe imepita') }}</span></div>
            <div class="track" role="img" :aria-label="t(`${money(p.paid)} paid of ${money(p.amount)}`, `${money(p.paid)} imelipwa kati ya ${money(p.amount)}`)"><i :style="{ width: (p.paid / p.amount) * 100 + '%', background: IN }"></i><i class="wait" :style="{ width: (Math.min(p.waiting, p.amount - p.paid) / p.amount) * 100 + '%' }"></i></div>
            <div v-if="p.contact" class="contact"><div><b>{{ p.contact.phone }}</b><div v-if="p.contact.email" class="small"><a :href="`mailto:${p.contact.email}`">{{ p.contact.email }}</a></div></div><Reach :phone="p.contact.phone" :words="wa(p)" /></div>
            <p v-if="p.waiting && all" class="small mb-0">{{ t(`${money(p.waiting)} waits to be confirmed.`, `${money(p.waiting)} inasubiri kuthibitishwa.`) }}</p>
            <ul v-if="!all && payments(p).length" class="paid"><li v-for="c in payments(p)" :key="c.id"><span>{{ date(c.paid_on) }} · {{ [c.method, c.reference].filter(Boolean).join(' ') }}</span><b class="num">{{ money(c.amount) }}</b><span v-if="c.status === 'pending'" class="badge b-wait">{{ t('Waits for the treasurer', 'Inasubiri mhazini') }}</span><StatusBadge v-else :status="c.status" /></li></ul>
            <div v-if="!all && p.paid < p.amount" class="d-flex flex-wrap gap-2"><button class="btn btn-primary" @click="paying = p">{{ t('Record a payment', 'Rekodi malipo') }}</button><button class="btn btn-outline-danger" @click="cancel(p)">{{ t('Cancel the pledge', 'Ondoa ahadi') }}</button></div></div>
        <p v-if="page.ready && !shown.length" class="text-secondary mb-0">{{ dates.from ? t('Nothing in this period.', 'Hakuna kitu kipindi hiki.') : all ? t('No pledges yet.', 'Bado hakuna ahadi.') : t('Promise an amount and give it little by little. Record each payment here and the treasurer confirms it.', 'Ahidi kiasi kisha lipa kidogo kidogo. Rekodi kila malipo hapa na mhazini atayathibitisha.') }}</p>
        <AppModal v-if="open" :title="t('Make a pledge', 'Weka ahadi')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="fund_id" :form="form" :label="t('For', 'Kwa ajili ya')" :options="funds.map((f) => ({ value: f.id, label: tr(f) }))" /><FormField name="amount" type="number" inputmode="numeric" min="1000" :form="form" :label="t('Amount (TZS)', 'Kiasi (TZS)')" required /><FormField name="due_on" type="date" :min="today()" :form="form" :label="t('I will finish by', 'Nitakamilisha kabla ya')" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <ContributionForm v-if="paying" :pledge="paying" @close="paying = null" />
    </div></div>
</template>

<style scoped>
.contact { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem 1rem; margin-top: .6rem; padding: .7rem .85rem; border-radius: .6rem; background: var(--c-soft); overflow-wrap: anywhere; } .contact .btn { display: inline-flex; align-items: center; gap: .4rem; }

.pledge { display: grid; gap: .75rem; padding: 1rem 0; } .pledge + .pledge { border-top: 1px solid var(--c-line); } .pledge:last-of-type { padding-bottom: 0; } .top { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem .9rem; } .who { flex: 1 1 12rem; }
.track { display: flex; height: 12px; border-radius: 6px; overflow: hidden; background: var(--c-soft); } .track i { display: block; } .wait { background: repeating-linear-gradient(135deg, var(--k-gold) 0 5px, transparent 5px 9px); }
.paid { list-style: none; margin: 0; padding: 0; } .paid li { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem .8rem; padding: .45rem 0; } .paid li > span:first-child { flex: 1 1 11rem; }
</style>

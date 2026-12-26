<script setup>
import { computed, ref } from 'vue';
import { act, ask, fund, store, useForm, usePage } from '../store';
import { date, money, t, today, tr } from '../i18n';
import { IN } from '../charts';
const props = defineProps({ all: Boolean });
const page = usePage(props.all ? 'pledges?all=1' : 'pledges', []);
const open = ref(false);
const funds = store.state.funds.filter((f) => f.is_open);
const form = useForm({ fund_id: (funds.find((f) => f.is_campaign) ?? funds[0])?.id, amount: '', due_on: '' });
const send = async () => { if (await form.send('POST', 'pledges')) { open.value = false; page.reload(); } };
const cancel = async (p) => { if (await ask(t('Cancel this pledge?', 'Uondoe ahadi hii?'))) { await act('DELETE', `pledges/${p.id}`); page.reload(); } };
const sum = (k) => page.data.reduce((s, p) => s + p[k], 0);
const late = (p) => p.paid < p.amount && p.due_on < today();
const shown = computed(() => page.data);
</script>

<template>
    <div class="card"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><h2 class="card-title mb-0">{{ all ? t('Pledges', 'Ahadi') : t('My pledges', 'Ahadi zangu') }}</h2><button v-if="!all" class="btn btn-sm btn-primary" @click="form.reset(); open = true">{{ t('Make a pledge', 'Weka ahadi') }}</button></div>
        <p v-if="all && shown.length">{{ t('Pledged', 'Zilizoahidiwa') }} <b class="num">{{ money(sum('amount')) }}</b> · {{ t('paid', 'zimelipwa') }} <b class="num">{{ money(sum('paid')) }}</b> · {{ t('remaining', 'zimebaki') }} <b class="num">{{ money(sum('amount') - sum('paid')) }}</b></p>
        <div v-for="p in shown" :key="p.id" class="list-row"><div><b>{{ all ? p.name : tr(fund(p.fund_id)) }}</b><div class="small text-secondary"><template v-if="all">{{ tr(fund(p.fund_id)) }} · </template>{{ t('by', 'hadi') }} {{ date(p.due_on) }}</div><div class="progress mt-1" style="max-width: 320px"><div class="progress-bar" :style="{ width: (p.paid / p.amount) * 100 + '%', background: IN }"></div></div></div><span class="num"><b>{{ money(p.paid) }}</b> / {{ p.amount.toLocaleString('en-US') }}</span><span v-if="p.paid >= p.amount" class="badge b-ok">{{ t('Fulfilled', 'Imekamilika') }}</span><span v-else-if="late(p)" class="badge b-no">{{ t('Past its date', 'Tarehe imepita') }}</span><button v-if="!all && p.paid < p.amount" class="btn btn-sm btn-outline-danger" @click="cancel(p)">{{ t('Cancel', 'Ondoa') }}</button></div>
        <p v-if="page.ready && !shown.length" class="text-secondary mb-0">{{ all ? t('No pledges yet.', 'Bado hakuna ahadi.') : t('Promise an amount and give it little by little. Confirmed contributions count towards it.', 'Ahidi kiasi kisha changia kidogo kidogo. Michango iliyothibitishwa inahesabiwa hapa.') }}</p>
        <AppModal v-if="open" :title="t('Make a pledge', 'Weka ahadi')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="fund_id" :form="form" :label="t('For', 'Kwa ajili ya')" :options="funds.map((f) => ({ value: f.id, label: tr(f) }))" /><FormField name="amount" type="number" inputmode="numeric" min="1000" :form="form" :label="t('Amount (TZS)', 'Kiasi (TZS)')" required /><FormField name="due_on" type="date" :min="today()" :form="form" :label="t('I will finish by', 'Nitakamilisha kabla ya')" required /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div></div>
</template>

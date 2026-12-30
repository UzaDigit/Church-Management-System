<script setup>
import { computed, ref } from 'vue';
import { act, ask, fund, store } from '../store';
import { inside, useDates } from '../dates';
import { date, money, t, tr } from '../i18n';
import HelpLine from '../components/HelpLine.vue';
import ContributionForm from '../components/ContributionForm.vue';
import Pledges from '../components/Pledges.vue';
import PayHere from '../components/PayHere.vue';
import Receipt from '../components/Receipt.vue';
const giving = ref(false);
const receipt = ref(null);
const withdraw = async (c) => { if (await ask(t(`Remove your waiting contribution of ${money(c.amount)}? It was not counted yet.`, `Uondoe mchango wako wa ${money(c.amount)} unaosubiri? Bado haujahesabiwa.`))) act('POST', `contributions/${c.id}/withdraw`); };
const dates = useDates(); const rows = computed(() => store.state.my_contributions.filter((c) => inside(dates.value, c.paid_on)));
const confirmed = computed(() => rows.value.filter((c) => c.status === 'confirmed'));
const byFund = computed(() => store.state.funds.map((f) => ({ f, total: confirmed.value.filter((c) => c.fund_id === f.id).reduce((s, c) => s + c.amount, 0) })).filter((x) => x.total));
const campaign = computed(() => store.state.funds.find((f) => f.is_campaign));
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('My contributions', 'Michango yangu') }}</h1><button class="btn btn-primary" @click="giving = true">{{ t('Contribute', 'Changia') }}</button></div>
        <div v-if="store.state.pay_to.length" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Pay into these KDTC accounts', 'Lipia kwenye akaunti hizi za KDTC') }}</h2><PayHere :accounts="store.state.pay_to" /><p class="small text-secondary mt-3 mb-0">{{ t('After paying, press Contribute and record it, so that the treasurer can confirm.', 'Ukishalipa, bonyeza Changia na urekodi, ili mhazini athibitishe.') }}</p></div></div>
        <HelpLine boxed topic="giving" :words="t('Shalom, I have a question about my contribution.', 'Shalom, nina swali kuhusu mchango wangu.')" />
        <DateRange v-if="store.state.my_contributions.length" v-model="dates" />
        <div class="row g-4">
            <div class="col-lg-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('What you gave to', 'Ulichochangia') }}</h2><div v-for="x in byFund" :key="x.f.id" class="list-row"><span>{{ tr(x.f) }}</span><b class="num">{{ money(x.total) }}</b></div><div class="list-row"><b>{{ t('Total', 'Jumla') }}</b><b class="num">{{ money(confirmed.reduce((s, c) => s + c.amount, 0)) }}</b></div></div></div></div>
            <div v-if="campaign" class="col-lg-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ tr(campaign) }}</h2><div class="d-flex flex-wrap justify-content-between"><b class="num">{{ money(campaign.received) }}</b><span class="text-secondary num">{{ t('of', 'kati ya') }} {{ money(campaign.goal) }}</span></div><div class="progress mt-2"><div class="progress-bar" :style="{ width: Math.min(100, (campaign.received / campaign.goal) * 100) + '%' }"></div></div></div></div></div>
        </div>
        <Pledges />
        <div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('History', 'Historia') }}</h2>
            <div v-for="c in rows" :key="c.id" class="list-row"><div><b>{{ tr(fund(c.fund_id)) }}</b><span v-if="c.purpose === 'calling'" class="badge b-wait ms-1">{{ t('Calling', 'Kufungua wito') }}</span><span v-if="c.pledge_id" class="badge b-ok ms-1">{{ t('Pledge', 'Ahadi') }}</span><div class="small text-secondary">{{ date(c.paid_on) }} · {{ c.method }} {{ c.reference }}</div><div v-if="c.status === 'rejected' && c.declined_reason" class="small text-danger">{{ t('Reason: ', 'Sababu: ') }}{{ c.declined_reason }}</div></div><b class="num">{{ money(c.amount) }}</b><button v-if="c.status === 'confirmed'" class="btn btn-sm btn-outline-primary" @click="receipt = c">{{ t('Receipt', 'Risiti') }}</button><div v-else class="d-flex align-items-center gap-2"><StatusBadge :status="c.status" /><button v-if="c.status === 'pending'" class="btn btn-sm btn-outline-danger" :disabled="store.busy" @click="withdraw(c)">{{ t('Remove', 'Ondoa') }}</button></div></div>
            <p v-if="!rows.length" class="text-secondary mb-0">{{ dates.from ? t('Nothing in this period.', 'Hakuna kitu kipindi hiki.') : t('You have not contributed yet.', 'Bado hujachangia.') }}</p></div></div>
        <ContributionForm v-if="giving" @close="giving = false" /><Receipt v-if="receipt" :row="receipt" @close="receipt = null" />
    </div>
</template>

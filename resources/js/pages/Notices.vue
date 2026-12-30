<script setup>
/** A new notice stands out until it is opened, or until all are marked as read. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { leave } from '../leave';
import { act, store } from '../store';
import PhoneAlerts from '../components/PhoneAlerts.vue';
import { clock, date, t, today, tr } from '../i18n';
const fresh = computed(() => store.state.notices.filter((n) => !n.read).length);
const router = useRouter();
const open = (n) => { if (!n.read) { n.read = true; act('POST', 'notices/read', { id: n.id }); } router.push({ name: n.page }); };
</script>

<template>
    <div class="d-grid gap-3"><div class="head d-flex flex-wrap align-items-center gap-2"><h1 class="mb-0 me-auto">{{ t('Notices', 'Taarifa') }}</h1><span v-if="fresh" class="tag">{{ t(`${fresh} new`, `Mpya ${fresh}`) }}</span><button v-if="fresh" type="button" class="btn btn-sm btn-outline-primary all" @click="act('POST', 'notices/read')">{{ t('Mark all as read', 'Weka zote kuwa zimesomwa') }}</button><button type="button" class="btn-close" :aria-label="t('Close', 'Funga')" @click="leave(router)"></button></div>
        <PhoneAlerts />
        <ul v-if="store.state.notices.length" class="card notices"><li v-for="n in store.state.notices" :key="n.id" :class="{ fresh: !n.read }">
            <div class="flex-grow-1"><p>{{ tr(n, 'text') }}</p><div class="when"><span v-if="!n.read" class="tag">{{ t('New', 'Mpya') }}</span><time :datetime="`${n.date}T${n.time}`"><template v-if="n.date === today()">{{ t('Today', 'Leo') }}, </template>{{ date(n.date) }} · {{ clock(n.time) }}</time></div></div>
            <button type="button" class="btn btn-sm" :class="n.read ? 'btn-outline-primary' : 'btn-primary'" @click="open(n)">{{ t('Open', 'Fungua') }}</button></li></ul>
        <div v-else class="card"><p class="card-body text-secondary mb-0">{{ t('Approvals, receipts and tasks meant for you appear here.', 'Idhini, risiti na kazi zinazokuhusu zitaonekana hapa.') }}</p></div></div>
</template>

<style scoped>
.btn-close { padding: 14px; } @media (max-width: 575px) { .all { order: 1; } }
.notices { list-style: none; margin: 0; padding: 0; overflow: hidden; } li { display: flex; align-items: center; gap: 1rem; padding: .85rem 1rem; } li + li { border-top: 1px solid var(--c-line); } p { margin: 0; overflow-wrap: anywhere; }
.when { display: flex; flex-wrap: wrap; align-items: center; gap: .2rem .6rem; margin-top: .25rem; color: var(--t-dim); font-size: .95rem; }
.fresh { background: var(--c-note); } .fresh p { font-weight: 800; } .fresh .when { color: var(--t-deep); } .tag { background: var(--k-gold); color: var(--k-ink); border-radius: 99px; padding: .05rem .6rem; font-size: .9rem; font-weight: 800; }
</style>

<script setup>
import { onBeforeUnmount } from 'vue';
import { act, store } from '../store';
import { date, t, tr } from '../i18n';
onBeforeUnmount(() => { if (store.state.me && store.state.notices?.some((n) => !n.read)) act('POST', 'notices/read'); });
</script>

<template>
    <div class="d-grid gap-3"><h1>{{ t('Notices', 'Taarifa') }}</h1>
        <div class="card"><div class="card-body"><div v-for="n in store.state.notices" :key="n.id" class="list-row"><div :class="{ 'fw-bold': !n.read }">{{ tr(n, 'text') }}<div class="small text-secondary fw-normal">{{ date(n.date) }}</div></div><RouterLink class="btn btn-sm btn-outline-primary" :to="{ name: n.page }">{{ t('Open', 'Fungua') }}</RouterLink></div><p v-if="!store.state.notices.length" class="text-secondary mb-0">{{ t('Approvals, receipts and tasks meant for you appear here.', 'Idhini, risiti na kazi zinazokuhusu zitaonekana hapa.') }}</p></div></div></div>
</template>

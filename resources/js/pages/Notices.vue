<script setup>
/** New notices stand out until this page is left; then they count as read. */
import { computed, onBeforeUnmount } from 'vue';
import { act, store } from '../store';
import { clock, date, t, today, tr } from '../i18n';
const fresh = computed(() => store.state.notices.filter((n) => !n.read).length);
onBeforeUnmount(() => { if (store.state.me && store.state.notices?.some((n) => !n.read)) act('POST', 'notices/read'); });
</script>

<template>
    <div class="d-grid gap-3"><div class="d-flex flex-wrap align-items-center gap-2"><h1 class="mb-0">{{ t('Notices', 'Taarifa') }}</h1><span v-if="fresh" class="tag">{{ t(`${fresh} new`, `Mpya ${fresh}`) }}</span></div>
        <ul v-if="store.state.notices.length" class="card notices"><li v-for="n in store.state.notices" :key="n.id" :class="{ fresh: !n.read }">
            <div class="flex-grow-1"><p>{{ tr(n, 'text') }}</p><div class="when"><span v-if="!n.read" class="tag">{{ t('New', 'Mpya') }}</span><time :datetime="`${n.date}T${n.time}`"><template v-if="n.date === today()">{{ t('Today', 'Leo') }}, </template>{{ date(n.date) }} · {{ clock(n.time) }}</time></div></div>
            <RouterLink class="btn btn-sm" :class="n.read ? 'btn-outline-primary' : 'btn-primary'" :to="{ name: n.page }">{{ t('Open', 'Fungua') }}</RouterLink></li></ul>
        <div v-else class="card"><p class="card-body text-secondary mb-0">{{ t('Approvals, receipts and tasks meant for you appear here.', 'Idhini, risiti na kazi zinazokuhusu zitaonekana hapa.') }}</p></div></div>
</template>

<style scoped>
.notices { list-style: none; margin: 0; padding: 0; overflow: hidden; } li { display: flex; align-items: center; gap: 1rem; padding: .85rem 1rem; } li + li { border-top: 1px solid var(--c-line); } p { margin: 0; overflow-wrap: anywhere; }
.when { display: flex; flex-wrap: wrap; align-items: center; gap: .2rem .6rem; margin-top: .25rem; color: var(--t-dim); font-size: .95rem; }
.fresh { background: var(--c-note); } .fresh p { font-weight: 800; } .fresh .when { color: var(--t-deep); } .tag { background: var(--k-gold); color: var(--k-ink); border-radius: 99px; padding: .05rem .6rem; font-size: .9rem; font-weight: 800; }
</style>

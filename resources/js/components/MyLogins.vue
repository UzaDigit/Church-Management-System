<script setup>
import { usePage } from '../store';
import { moment, t } from '../i18n';
import { place } from '../places';
/** The member sees the same that administrators see about them. */
const page = usePage('my-logins', []);
</script>

<template>
    <div class="card"><div class="card-body"><h2 class="card-title">{{ t('Where my account was used', 'Akaunti yangu ilipotumika') }}</h2><p class="small text-secondary">{{ t('You and the administrators see this. The place comes from the internet and is approximate. If one is not yours, change your password.', 'Wewe na wasimamizi mnaona hii. Mahali panatokana na intaneti na ni makadirio. Kama kuna ambapo si wewe, badili nenosiri.') }}</p>
        <div v-for="(r, i) in page.data" :key="i" class="list-row"><div><b>{{ place(r) }}</b><div class="small text-secondary">{{ r.device ?? '–' }}</div></div><span class="small">{{ moment(r.at) }}</span></div><p v-if="page.ready && !page.data.length" class="mb-0">{{ t('Nothing yet.', 'Bado hakuna.') }}</p></div></div>
</template>

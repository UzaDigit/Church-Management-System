<script setup>
import { date, t, tr } from '../i18n';
/** At the foot of a report: the signatures drawn on the screen, or two lines to sign on paper. */
defineProps({ people: Array });
</script>

<template>
    <div v-if="people?.length" class="signed"><div v-for="s in people" :key="s.id"><div class="ink"><img :src="s.image" :alt="t('Signature of ', 'Saini ya ') + s.name"></div><b>{{ s.name }}</b><small>{{ tr(s, 'role') }} · {{ date(s.signed) }}</small></div></div>
    <div v-else class="lines"><div>{{ t('Prepared by (Treasurer)', 'Imeandaliwa na (Mhazini)') }}</div><div>{{ t('Approved by', 'Imeidhinishwa na') }}</div></div>
</template>

<style scoped>
.signed { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(45%, 210px), 1fr)); gap: 1.4rem 2rem; margin-top: 2rem; break-inside: avoid; line-height: 1.3; } .ink { height: 80px; display: flex; align-items: flex-end; padding: 0 .5rem; margin-bottom: .35rem; background: #fff; border-radius: .3rem .3rem 0 0; border-bottom: 1px solid var(--t-act); } .ink img { max-width: 100%; max-height: 78px; } small { display: block; color: var(--t-dim); }
.lines { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-top: 3.2rem; break-inside: avoid; } .lines div { border-top: 1px solid var(--t-act); padding-top: .3rem; }
@media print { .signed { margin-top: .6rem; gap: .6rem 2rem; } .ink { height: 54px; } .ink img { max-height: 52px; } .lines { margin-top: 1.8rem; } }
</style>

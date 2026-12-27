<script setup>
import { me, usePage } from '../store';
import { t, tr } from '../i18n';
const page = usePage('public/leaders', { leaders: [] });
const first = (n) => n.replace(/^((Eng|Dr|Rev|Mr|Mrs|Ms|Pr|Mwl|Mch|Askofu|Bishop|Archbishop|Pastor)\.?\s+)+/i, '').split(' ').slice(0, 2).map((w) => w[0]).join('').toUpperCase();
</script>

<template>
    <section v-if="page.data.leaders.length" id="leaders" class="leaders"><div class="container-xl"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4"><h2 class="mb-0">{{ t('Our leaders', 'Viongozi wetu') }}</h2><RouterLink v-if="me?.role === 'admin'" class="btn btn-sm btn-primary" to="/app/site?leader=new">{{ t('Add a leader', 'Ongeza kiongozi') }}</RouterLink></div>
        <ul><li v-for="l in page.data.leaders" :key="l.id"><img v-if="l.photo" :src="l.photo" :alt="l.name" loading="lazy" width="600" height="750"><div v-else class="none" aria-hidden="true">{{ first(l.name) }}</div><div><h3>{{ l.name }}</h3><p class="role">{{ tr(l, 'role') }}</p><p v-if="tr(l, 'bio')" class="words bio">{{ tr(l, 'bio') }}</p></div></li></ul></div></section>
</template>

<style scoped>
.leaders { padding: clamp(36px, 5vw, 72px) 0; background: #e4eae0; } h2 { font-size: clamp(32px, 4vw, 46px); margin-bottom: 1.25rem; }
ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 1.8rem 2rem; } li { display: grid; grid-template-columns: 112px minmax(0, 1fr); gap: 1.1rem; align-items: start; }
img, .none { width: 100%; aspect-ratio: 4 / 5; height: auto; object-fit: cover; border-radius: .7rem; display: block; } .none { display: flex; align-items: center; justify-content: center; background: var(--k-teal); color: var(--k-gold); font-size: 2.4rem; font-weight: 900; }
h3 { font-size: 1.4rem; line-height: 1.15; margin: 0; } .role { color: var(--k-act); font-weight: 800; margin: .15rem 0 .5rem; } .bio { margin: 0; line-height: 1.45; }
@media (min-width: 700px) { ul { grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); } li { grid-template-columns: minmax(0, 1fr); align-content: start; } .none { font-size: 4.5rem; } }
</style>

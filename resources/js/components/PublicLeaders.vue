<script setup>
import { computed } from 'vue';
import { me, usePage } from '../store';
import { t, tr } from '../i18n';
/** Our leader, the founder only, then our leadership and our management. */
const page = usePage('public/leaders', { leaders: [] });
const head = computed(() => page.data.leaders.find((l) => l.is_head)); 
const admin = computed(() => me.value?.role === 'admin');
const teams = computed(() => [['leadership', t('Our leadership', 'Uongozi wetu')], ['management', t('Our management', 'Menejimenti yetu')]].map(([id, title]) => ({ id, title, rows: page.data.leaders.filter((l) => !l.is_head && l.team === id) })).filter((g) => g.rows.length || (admin.value && page.ready)));
const first = (n) => n.replace(/^((Eng|Dr|Rev|Mr|Mrs|Ms|Pr|Mwl|Mch|Askofu|Bishop|Archbishop|Pastor)\.?\s+)+/i, '').split(' ').slice(0, 2).map((w) => w[0]).join('').toUpperCase();
</script>

<template>
    <section v-if="head" id="leaders" class="leaders"><div class="container-xl"><h2>{{ t('Our Visionary Leader', 'Kiongozi wetu wa Maono') }}</h2>
        <div class="head"><img v-if="head.photo" :src="head.photo" :alt="head.name" loading="lazy" width="600" height="750"><div v-else class="none" aria-hidden="true">{{ first(head.name) }}</div><div><h3>{{ head.name }}</h3><p class="role">{{ tr(head, 'role') }}</p><p v-if="tr(head, 'bio')" class="words bio">{{ tr(head, 'bio') }}</p><RouterLink to="/about">{{ t('Read our story', 'Soma hadithi yetu') }}</RouterLink></div></div></div></section>
    <section v-for="g in teams" :id="g.id" :key="g.id" class="leaders team"><div class="container-xl"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4"><h2 class="mb-0">{{ g.title }}</h2><RouterLink v-if="admin" class="btn btn-sm btn-primary" :to="`/app/site?leader=${g.id}`">{{ t('Add a person', 'Ongeza mtu') }}</RouterLink></div>
        <p v-if="!g.rows.length" class="mb-0">{{ t('Nobody is shown here yet, so visitors do not see this part. People you appoint appear after they agree on their profile page.', 'Bado hakuna anayeonekana hapa, kwa hiyo wageni hawaioni sehemu hii. Unaowateua wataonekana wakishakubali kwenye Wasifu wangu.') }}</p>
        <ul v-else><li v-for="l in g.rows" :key="l.id"><img v-if="l.photo" :src="l.photo" :alt="l.name" loading="lazy" width="600" height="750"><div v-else class="none" aria-hidden="true">{{ first(l.name) }}</div><div><h3>{{ l.name }}</h3><p class="role">{{ tr(l, 'role') }}</p><p v-if="tr(l, 'bio')" class="words bio">{{ tr(l, 'bio') }}</p></div></li></ul></div></section>
</template>

<style scoped>
.leaders { padding: clamp(36px, 5vw, 72px) 0; background: var(--c-soft); } .team { background: none; } .team + .team { padding-top: 0; } h2 { font-size: clamp(32px, 4vw, 46px); margin-bottom: 1.25rem; }
ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 1.8rem 2rem; } li { display: grid; grid-template-columns: 112px minmax(0, 1fr); gap: 1.1rem; align-items: start; }
img, .none { width: 100%; aspect-ratio: 4 / 5; height: auto; object-fit: cover; border-radius: .7rem; display: block; } .none { display: flex; align-items: center; justify-content: center; background: var(--k-teal); color: var(--k-gold); font-size: 2.4rem; font-weight: 900; }
h3 { font-size: 1.4rem; line-height: 1.15; margin: 0; } .role { color: var(--t-act); font-weight: 800; margin: .15rem 0 .5rem; } .bio { margin: 0; line-height: 1.45; }
.head { display: grid; gap: 1.2rem; } .head h3 { font-size: clamp(1.8rem, 3.4vw, 2.6rem); } .head .role { font-size: 1.2rem; } .head .bio { font-size: 1.2rem; max-width: 36em; margin-bottom: 1rem; } .head .none { font-size: 5rem; } .head img, .head .none { max-width: 340px; }
@media (min-width: 700px) { ul { grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); } li { grid-template-columns: minmax(0, 1fr); align-content: start; } li .none { font-size: 4.5rem; } .head { grid-template-columns: 340px minmax(0, 1fr); gap: 3rem; align-items: center; } }
</style>

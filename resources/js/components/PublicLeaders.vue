<script setup>
import ShortText from './ShortText.vue';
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
        <div class="head"><img v-if="head.photo" :src="head.photo" :alt="head.name" loading="lazy" width="600" height="750"><div v-else class="none" aria-hidden="true">{{ first(head.name) }}</div><div><h3>{{ head.name }}</h3><p class="role">{{ tr(head, 'role') }}</p><ShortText v-if="tr(head, 'bio')" class="bio" :text="tr(head, 'bio')" :lines="5" :about="head.name" /><RouterLink to="/about">{{ t('Read our story', 'Soma hadithi yetu') }}</RouterLink></div></div></div></section>
    <div v-if="teams.length" class="teams" :class="{ beside: teams.length === 2 && teams.every((g) => g.rows.length <= 2) }"><section v-for="g in teams" :id="g.id" :key="g.id" class="leaders team"><div class="container-xl"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4"><h2 class="mb-0">{{ g.title }}</h2><RouterLink v-if="admin" class="btn btn-sm btn-primary" :to="`/app/site?leader=${g.id}`">{{ t('Add a person', 'Ongeza mtu') }}</RouterLink></div>
        <p v-if="!g.rows.length" class="mb-0">{{ t('Nobody is shown here yet, so visitors do not see this part. People you appoint appear after they agree on their profile page.', 'Bado hakuna anayeonekana hapa, kwa hiyo wageni hawaioni sehemu hii. Unaowateua wataonekana wakishakubali kwenye Wasifu wangu.') }}</p>
        <ul v-else :class="{ solo: g.rows.length === 1 }"><li v-for="l in g.rows" :key="l.id"><img v-if="l.photo" :src="l.photo" :alt="l.name" loading="lazy" width="600" height="750"><div v-else class="none" aria-hidden="true">{{ first(l.name) }}</div><div><h3>{{ l.name }}</h3><p class="role">{{ tr(l, 'role') }}</p><ShortText v-if="tr(l, 'bio')" class="bio" :text="tr(l, 'bio')" :about="l.name" /></div></li></ul></div></section></div>
</template>

<style scoped>
.leaders { padding: clamp(34px, 3.6vw, 54px) 0; background: var(--c-soft); } .team { background: none; } .team + .team { padding-top: 0; } h2 { font-size: clamp(32px, 4vw, 46px); margin-bottom: 1.25rem; }
ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 1.8rem 2rem; } li { display: grid; grid-template-columns: 112px minmax(0, 1fr); gap: 1.1rem; align-items: start; }
img, .none { width: 100%; aspect-ratio: 4 / 5; height: auto; object-fit: cover; border-radius: .7rem; display: block; } .none { display: flex; align-items: center; justify-content: center; background: var(--k-teal); color: var(--k-gold); font-size: 2.4rem; font-weight: 900; }
h3 { font-size: 1.4rem; line-height: 1.15; margin: 0; } .role { color: var(--t-act); font-weight: 800; margin: .15rem 0 .5rem; } .bio { margin: 0; line-height: 1.45; }
.head { display: grid; gap: 1.2rem; } .head h3 { font-size: clamp(1.8rem, 3.4vw, 2.6rem); } .head .role { font-size: 1.2rem; } .head .bio { font-size: 1.2rem; max-width: 36em; margin-bottom: .4rem; } .head .none { font-size: 5rem; } .head img, .head .none { max-width: 260px; }
@media (min-width: 700px) { ul { grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); } li { grid-template-columns: 124px minmax(0, 1fr); } .solo { grid-template-columns: minmax(0, 640px); } .head { grid-template-columns: 250px minmax(0, 1fr); gap: 2.4rem; align-items: center; } .head .bio { max-width: 46em; } }
/* Two small teams stand side by side on a computer. */
@media (min-width: 992px) { .beside { display: grid; grid-template-columns: 1fr 1fr; max-width: 1320px; margin: 0 auto; } .beside .team { padding-top: clamp(34px, 3.6vw, 54px); } .beside ul, .beside .solo { grid-template-columns: minmax(0, 1fr); } }
</style>

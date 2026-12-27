<script setup>
import { computed, ref } from 'vue';
import { me } from '../store';
import { locale, t } from '../i18n';
import { printAs } from '../period';
import { GROUPS, GUIDE } from '../guide';
/** The user guide: only the topics of what this person may do, to search, open and print. */
const q = ref(''); const open = ref({});
const mine = computed(() => GUIDE.map((g, i) => ({ ...g, id: i, ...g[locale.lang] })).filter((g) => !g.for || me.value.can[g.for]));
const found = computed(() => { const w = q.value.trim().toLowerCase(); return w ? mine.value.filter((g) => [g.title, ...g.steps].join(' ').toLowerCase().includes(w)) : mine.value; });
const groups = computed(() => Object.entries(GROUPS).map(([k, [en, sw]]) => ({ k, name: t(en, sw), rows: found.value.filter((g) => g.group === k) })).filter((g) => g.rows.length));
const shown = (g) => open.value[g.id] || q.value.trim();
const parts = (s) => s.split('**').map((w, i) => ({ w, b: i % 2 === 1 }));
</script>

<template>
    <div class="d-grid gap-4" style="max-width: 860px">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h1 class="mb-0">{{ t('User guide', 'Mwongozo wa matumizi') }}</h1><button class="btn btn-outline-primary d-print-none" @click="printAs(t('KDTC user guide', 'KDTC mwongozo wa matumizi'))">{{ t('PDF or print', 'PDF au chapisha') }}</button></div>
        <input v-model="q" type="search" class="form-control d-print-none" :aria-label="t('Search the guide', 'Tafuta kwenye mwongozo')" :placeholder="t('What do you want to do?', 'Unataka kufanya nini?')">
        <p v-if="!groups.length" class="mb-0">{{ t('Nothing about that yet. Try another word.', 'Hakuna kuhusu hilo bado. Jaribu neno lingine.') }}</p>
        <section v-for="g in groups" :key="g.k" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ g.name }}</h2>
            <div v-for="r in g.rows" :key="r.id" class="topic"><button type="button" :aria-expanded="!!shown(r)" :aria-controls="`g-${r.id}`" @click="open = { ...open, [r.id]: !open[r.id] }"><span>{{ r.title }}</span><svg viewBox="0 0 12 8" width="13" height="9" aria-hidden="true"><path d="M1 1.5l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" /></svg></button>
                <div :id="`g-${r.id}`" class="steps" :class="{ shut: !shown(r) }"><ol><li v-for="(s, i) in r.steps" :key="i"><template v-for="(p, n) in parts(s)" :key="n"><b v-if="p.b">{{ p.w }}</b><template v-else>{{ p.w }}</template></template></li></ol><RouterLink class="btn btn-sm btn-outline-primary d-print-none" :to="{ name: r.page }">{{ t('Go to the page', 'Nenda kwenye ukurasa') }}</RouterLink></div></div></div></section>
    </div>
</template>

<style scoped>
.topic { border-top: 1px solid var(--bs-border-color); } .topic > button { display: flex; align-items: center; justify-content: space-between; gap: 1rem; width: 100%; min-height: 50px; border: 0; background: none; color: inherit; font-weight: 700; text-align: left; } .topic svg { flex: none; transition: transform .15s; } .topic [aria-expanded='true'] svg { transform: rotate(180deg); }
.steps { padding: 0 0 1.1rem; } .steps.shut { display: none; } .steps ol { padding-left: 1.3rem; margin-bottom: .8rem; } .steps li { margin-bottom: .35rem; max-width: 68ch; }
@media print { .steps.shut { display: block; } .topic svg { display: none; } .topic { break-inside: avoid; } }
</style>

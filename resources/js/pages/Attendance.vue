<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, department, say, store } from '../store';
import { word } from '../labels';
import { clock, date, named, t, today, tr, weekday } from '../i18n';
/** The office operator's page: names are already here, one tap says the person came. */
const day = ref(/^\d{4}-\d{2}-\d{2}$/.test(useRoute().query.date) ? useRoute().query.date : today());
const near = computed(() => { const list = store.state.activities.filter((a) => !a.month_only); return [[...list].reverse().find((a) => a.starts_on < day.value), list.find((a) => a.starts_on > day.value)].filter(Boolean); });
 const data = ref(null); const problem = ref(''); const q = ref(''); const left = ref(false);
const adding = ref(null); const find = ref(''); const saving = ref(new Set());
let asked = 0;
const load = async () => { const n = ++asked; problem.value = ''; try { const r = await api('GET', `attendance?date=${day.value}`); if (n === asked) data.value = r; } catch (e) { if (n === asked) problem.value = e.message; } };
watch(day, () => { data.value = null; q.value = ''; load(); }, { immediate: true });
const shift = (n) => { const [y, m, d] = day.value.split('-').map(Number); const x = new Date(y, m - 1, d + n); day.value = `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`; };
const shown = (l) => l.people.filter((p) => (!left.value || !p.came) && p.name.toLowerCase().includes(q.value.toLowerCase()));
const came = (l) => l.people.filter((p) => p.came).length;
const key = (l, p) => `${l.type}-${l.id}-${p.id}`;
const others = computed(() => (adding.value ? (store.state.people ?? []).filter((p) => !adding.value.people.some((x) => x.id === p.id) && p.name.toLowerCase().includes(find.value.toLowerCase())).slice(0, 30) : []));
async function tick(l, p) {
    const k = key(l, p); if (!l.can_tick || saving.value.has(k)) return;
    saving.value = new Set(saving.value).add(k); p.came = !p.came;
    try { await api('POST', 'attendance', { type: l.type, id: l.id, user_id: p.id, came: p.came }); } catch (e) { p.came = !p.came; say(e.message); }
    const s = new Set(saving.value); s.delete(k); saving.value = s;
}
async function add(p) {
    const l = adding.value;
    try { await api('POST', 'attendance', { type: l.type, id: l.id, user_id: p.id, came: true }); adding.value = null; say(t(`${p.name} is marked as present`, `${p.name} amewekewa tiki`)); load(); } catch (e) { say(e.message); }
}
</script>

<template>
    <div class="d-grid gap-3">
        <div><h1>{{ t('Attendance', 'Mahudhurio') }}</h1><p class="mb-0">{{ t('These people put their own names down. Tap the name of each one who has really come.', 'Watu hawa wamejiandikisha wenyewe. Gusa jina la kila aliyekuja kweli.') }}</p></div>
        <div class="d-flex align-items-center gap-2"><button class="btn btn-outline-primary turn" :aria-label="t('Previous day', 'Siku iliyopita')" @click="shift(-1)">‹</button><div class="flex-grow-1 text-center"><b class="fs-5">{{ day === today() ? t('Today', 'Leo') + ', ' : '' }}{{ weekday(day) }}</b><div>{{ date(day) }}</div></div><button class="btn btn-outline-primary turn" :aria-label="t('Next day', 'Siku inayofuata')" @click="shift(1)">›</button></div>
        <button v-if="day !== today()" class="btn btn-link p-0" @click="day = today()">{{ t('Back to today', 'Rudi leo') }}</button>
        <p v-if="problem" class="text-danger mb-0">{{ problem }} <button class="btn btn-link p-0 align-baseline" @click="load">{{ t('Try again', 'Jaribu tena') }}</button></p>

        <template v-if="data">
            <div v-if="data.waiting.length" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Say they took a class', 'Wamesema wamehudhuria darasa') }}</h2><p class="small text-secondary mb-2">{{ t('Open the day, check, then tick.', 'Fungua siku hiyo, hakiki, kisha weka tiki.') }}</p><button v-for="w in data.waiting" :key="w.date + w.class + w.week" class="btn btn-sm btn-outline-primary me-2 mb-2" @click="day = w.date">{{ date(w.date) }} · {{ named(w, 'class') }}, {{ w.week }} ({{ w.count }})</button></div></div>
            <template v-if="data.lists.length"><input v-model="q" type="search" class="form-control" :aria-label="t('Search for a name', 'Tafuta jina')" :placeholder="t('Search for a name', 'Tafuta jina')"><div class="form-check"><input id="left" v-model="left" type="checkbox" class="form-check-input"><label for="left" class="form-check-label">{{ t('Only those not ticked yet', 'Wasiowekewa tiki tu') }}</label></div></template>
            <div v-else class="card"><div class="card-body"><p>{{ t('There is no event or class on this day.', 'Hakuna tukio wala darasa siku hii.') }}</p><button v-for="a in near" :key="a.id" type="button" class="jump" @click="day = a.starts_on"><small>{{ a.starts_on < day ? t('Before', 'Lililopita') : t('Next', 'Linalofuata') }}</small><b>{{ tr(a, 'title') }}</b><span>{{ weekday(a.starts_on) }}, {{ date(a.starts_on) }}</span></button></div></div>

            <section v-for="l in data.lists" :key="l.type + l.id" class="card"><div class="card-body">
                <div class="d-flex justify-content-between gap-3"><div><h2 class="card-title mb-0">{{ tr(l, 'title') }}</h2><div class="small text-secondary">{{ [l.class ? named(l, 'class') : t('Event', 'Tukio'), l.time && clock(l.time)].filter(Boolean).join(' · ') }}</div></div><div class="text-end"><b class="fs-3 num">{{ came(l) }}/{{ l.people.length }}</b><div class="small">{{ t('came', 'wamefika') }}</div></div></div>
                <p v-if="!l.can_tick" class="note mt-2 mb-0">{{ t('The day has not come yet. You can see who put their name down; ticking opens on the day.', 'Siku yake bado haijafika. Unaona waliojiandikisha; tiki zitafunguka siku hiyo.') }}</p>
                <div class="mt-3"><button v-for="p in shown(l)" :key="p.id" type="button" class="person" :class="{ on: p.came }" role="checkbox" :aria-checked="p.came" :disabled="!l.can_tick" @click="tick(l, p)"><span class="box" aria-hidden="true"><svg v-if="p.came" viewBox="0 0 16 16"><path d="M3 8.5l3.2 3.2L13 5" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" /></svg></span><span class="flex-grow-1"><b>{{ p.name }}</b><span class="d-block small text-secondary">{{ [tr(department(p.department_id)), p.phone].filter(Boolean).join(' · ') }}</span><span v-if="p.says && !p.came" class="badge b-wait">{{ t('says they came', 'amesema alikuja') }}</span><span v-if="p.away && !p.came" class="badge b-wait">{{ t('said they will not come', 'alisema hatakuja') }}: {{ word('absence', p.away.reason) }}</span><span v-if="!p.listed" class="badge b-plain">{{ t('had not put their name down', 'hakujiandikisha') }}</span></span></button></div>
                <p v-if="!l.people.length" class="text-secondary mb-2">{{ t('Nobody has put their name down yet.', 'Bado hakuna aliyejiandikisha.') }}</p><p v-else-if="!shown(l).length" class="text-secondary mb-2">{{ t('No name to show.', 'Hakuna jina la kuonyesha.') }}</p>
                <button v-if="l.can_tick" class="btn btn-sm btn-outline-primary mt-2" @click="find = ''; adding = l">{{ t('Came without enrolling', 'Amekuja bila kujiandikisha') }}</button>
            </div></section>
        </template>
        <p v-else-if="!problem" class="text-secondary mb-0">{{ t('Loading…', 'Inapakia…') }}</p>

        <AppModal v-if="adding" :title="t('Came without enrolling', 'Amekuja bila kujiandikisha')" @close="adding = null"><label class="form-label" for="who">{{ t('Name of the member', 'Jina la mwanachama') }}</label><input id="who" v-model="find" type="search" class="form-control mb-2"><p v-if="adding.type === 'class'" class="small text-secondary">{{ t('They will also be enrolled in this class.', 'Pia ataandikishwa kwenye darasa hili.') }}</p><button v-for="p in others" :key="p.id" type="button" class="person" @click="add(p)"><b>{{ p.name }}</b></button><p v-if="!others.length" class="text-secondary mb-0">{{ t('No other member by that name.', 'Hakuna mwanachama mwingine kwa jina hilo.') }}</p></AppModal>
    </div>
</template>

<style scoped>
.jump { display: block; width: 100%; padding: .7rem .9rem; margin-top: .6rem; border: 1px solid var(--c-line); border-radius: .7rem; background: var(--c-soft); color: inherit; text-align: left; line-height: 1.3; } .jump > * { display: block; } .jump small { color: var(--t-act); font-weight: 700; }
.turn { width: 52px; font-size: 1.6rem; line-height: 1; padding: 0; } .note { background: var(--c-note); border-radius: .5rem; padding: .7rem 1rem; }
.person { display: flex; align-items: center; gap: .85rem; width: 100%; min-height: 60px; padding: .6rem .5rem; border: 0; border-top: 1px solid var(--bs-border-color); background: none; color: inherit; text-align: left; } .person.on { background: var(--c-soft); } .person:disabled { opacity: .8; }
.box { flex: none; width: 34px; height: 34px; display: grid; place-items: center; border: 2px solid #8a9ba0; border-radius: .5rem; background: var(--c-raise); } .on .box { background: var(--k-act); border-color: var(--t-act); } .box svg { width: 24px; }
</style>

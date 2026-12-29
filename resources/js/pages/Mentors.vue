<script setup>
import { computed, ref } from 'vue';
import { me, store, useForm, usePage } from '../store';
import { MENTOR_ENDS, WAYS, options } from '../labels';
import SearchPick from '../components/SearchPick.vue';
import { date, t } from '../i18n';
/** For those who give mentors: who has nobody, who went quiet, and who disciples whom. */
const page = usePage('mentors/all', { people: [], pairs: [], alone: [], ended: [], quiet_days: 21 });
const quiet = computed(() => page.data.pairs.filter((p) => p.quiet));
const both = computed(() => { const has = new Set(page.data.pairs.map((p) => p.disciple_id)); return new Set(page.data.pairs.map((p) => p.mentor_id).filter((id) => has.has(id))).size; });
const tab = ref('alone');
const tabs = computed(() => [['alone', t('Have nobody', 'Hawana mlezi'), page.data.alone.length], ['pairs', t('Walk together', 'Wanatembea pamoja'), page.data.pairs.length], ['quiet', t('Gone quiet', 'Wamenyamaza'), quiet.value.length], ['tree', t('Who disciples whom', 'Nani anamlea nani'), null], ['ended', t('Ended', 'Waliomaliza'), page.data.ended.length]]);
const q = ref(''); const hit = (...names) => names.join(' ').toLowerCase().includes(q.value.trim().toLowerCase());
// ---- the tree: people with disciples and no mentor stand at the top
const tree = computed(() => {
    const down = {}; page.data.pairs.forEach((p) => { (down[p.mentor_id] ??= { name: p.mentor, rows: [] }).rows.push(p); });
    const has = new Set(page.data.pairs.map((p) => p.disciple_id)); const out = [];
    const walk = (id, name, deep) => { if (deep > 30) return; out.push({ id: `${deep}-${id}`, name, deep, n: down[id]?.rows.length ?? 0 }); down[id]?.rows.forEach((p) => walk(p.disciple_id, p.disciple, deep + 1)); };
    Object.keys(down).filter((id) => !has.has(Number(id))).forEach((id) => walk(id, down[id].name, 0));
    return out;
});
// ---- giving a mentor
const giving = ref(null); const form = useForm({ disciple_id: null, mentor_id: null });
const person = (id) => page.data.people.find((p) => p.id === id);
const sex = (p) => ({ male: t('man', 'mwanaume'), female: t('woman', 'mwanamke') })[p?.gender];
const start = (id, name, now = null) => { form.reset({ disciple_id: id, mentor_id: null }); giving.value = { id, name, now }; };
// The same gender first, then those with the fewest disciples.
const choices = computed(() => { const d = person(giving.value?.id); return page.data.people.filter((p) => p.id !== giving.value?.id && p.id !== giving.value?.now && !p.young).sort((a, b) => (b.gender === d?.gender) - (a.gender === d?.gender) || a.disciples - b.disciples).map((p) => ({ value: p.id, label: p.name, note: [sex(p), p.disciples ? t(`disciples ${p.disciples}`, `analea ${p.disciples}`) : t('free', 'hana mtu')].filter(Boolean).join(', ') })); });
const warn = computed(() => { const [d, m] = [person(giving.value?.id), person(form.data.mentor_id)]; return d && m ? [d.gender && m.gender && d.gender !== m.gender && t('They are not of the same gender. Walks like this are usually man with man and woman with woman.', 'Si wa jinsia moja. Kwa kawaida ulezi huu ni mwanaume na mwanaume, mwanamke na mwanamke.'), d.young && t('The disciple is under 18. Tell the parent or guardian first.', 'Mwanafunzi ana chini ya miaka 18. Mjulishe kwanza mzazi au mlezi wake.')].filter(Boolean) : []; });
const give = async () => { if (await form.send('POST', 'mentors')) { giving.value = null; page.reload(); } };
const ending = ref(null); const end = useForm({ why: 'moved' });
const finish = async () => { if (await end.send('POST', `mentors/${ending.value.id}/end`)) { ending.value = null; page.reload(); } };
</script>

<template>
    <div class="d-grid gap-4">
        <h1 class="mb-0">{{ t('Mentors and disciples', 'Walezi na wanafunzi') }}</h1>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.ready">
            <p class="lead mb-0">{{ t(`${page.data.pairs.length} of ${page.data.people.length} members have someone who walks with them. ${both} of them disciple another.`, `Wanachama ${page.data.pairs.length} kati ya ${page.data.people.length} wana mtu wa kutembea naye. ${both} kati yao wanalea mwingine.`) }}</p>
            <div v-if="store.state.walk?.disciples.length" class="own"><div><b>{{ t('You disciple ', 'Unamlea ') }}{{ store.state.walk.disciples.length > 4 ? t(`${store.state.walk.disciples.length} people`, `watu ${store.state.walk.disciples.length}`) : store.state.walk.disciples.map((x) => x.name).join(', ') }}</b><div>{{ t('Write each meeting, the prayer points and the next step on your own page. The office does not see the prayer points.', 'Andika kila mkutano, mambo ya kuombea na hatua inayofuata kwenye ukurasa wako. Ofisi haioni mambo ya kuombea.') }}</div></div><RouterLink class="btn btn-primary" :to="{ name: 'discipleship' }">{{ t('Record a meeting', 'Rekodi mkutano') }}</RouterLink></div>
            <div class="tabs" role="group"><button v-for="[k, label, n] in tabs" :key="k" type="button" :aria-pressed="tab === k" @click="tab = k">{{ label }}<i v-if="n">{{ n }}</i></button></div>
            <input v-if="tab !== 'tree'" v-model="q" type="search" class="form-control" :aria-label="t('Search a name', 'Tafuta jina')" :placeholder="t('Search a name', 'Tafuta jina')">
            <div class="card"><div class="card-body">
                <template v-if="tab === 'alone'"><div v-for="p in page.data.alone.filter((x) => hit(x.name))" :key="p.id" class="list-row"><div><b>{{ p.name }}</b> <span v-if="p.asked_on" class="badge b-no">{{ t('Asked on ', 'Ameomba ') }}{{ date(p.asked_on) }}</span> <span v-if="p.new" class="badge b-ok">{{ t('New believer', 'Mwamini mpya') }}</span> <span v-if="p.leads" class="badge b-plain">{{ t('Leader', 'Kiongozi') }}</span><div v-if="p.disciples" class="small text-secondary">{{ t(`Disciples ${p.disciples}`, `Analea ${p.disciples}`) }}</div></div><button class="btn btn-sm btn-primary" @click="start(p.id, p.name)">{{ t('Give a mentor', 'Mpe mlezi') }}</button></div><p v-if="!page.data.alone.length" class="mb-0">{{ t('Everyone has someone. Praise God.', 'Kila mtu ana wa kutembea naye. Mungu asifiwe.') }}</p></template>
                <template v-else-if="tab === 'pairs' || tab === 'quiet'"><div v-for="p in (tab === 'quiet' ? quiet : page.data.pairs).filter((x) => hit(x.mentor, x.disciple))" :key="p.id" class="list-row"><div><b>{{ p.disciple }}</b> <span v-if="p.quiet" class="badge b-no">{{ t('Quiet', 'Kimya') }}</span><div>{{ t('walks with ', 'analelewa na ') }}<b>{{ p.mentor }}</b></div><div class="small text-secondary">{{ p.last_on ? t(`Met ${p.count} times, last on ${date(p.last_on)}`, `Wamekutana mara ${p.count}, mwisho ${date(p.last_on)}`) : t(`Since ${date(p.started_on)}, not met yet`, `Tangu ${date(p.started_on)}, bado hawajakutana`) }}</div><details v-if="p.topics.length" class="small"><summary>{{ t('Last topics', 'Mada za mwisho') }}</summary><div v-for="x in p.topics" :key="x.met_on + x.topic">{{ date(x.met_on) }}: {{ x.topic }} ({{ WAYS[x.way]() }})</div></details></div><div class="d-flex flex-wrap gap-2"><RouterLink v-if="p.mentor_id === me.id" class="btn btn-sm btn-primary" :to="{ name: 'discipleship', query: { record: p.id } }">{{ t('Record a meeting', 'Rekodi mkutano') }}</RouterLink><button class="btn btn-sm btn-outline-primary" @click="start(p.disciple_id, p.disciple, p.mentor_id)">{{ t('Change the mentor', 'Badili mlezi') }}</button><button class="btn btn-sm btn-outline-danger" @click="end.reset({ why: 'moved' }); ending = p">{{ t('End', 'Maliza') }}</button></div></div><p v-if="!(tab === 'quiet' ? quiet : page.data.pairs).length" class="text-secondary mb-0">{{ tab === 'quiet' ? t(`Nobody. Everyone met within ${page.data.quiet_days} days.`, `Hakuna. Wote wamekutana ndani ya siku ${page.data.quiet_days}.`) : t('None yet. Begin with those who have nobody.', 'Bado hakuna. Anza na wasio na mlezi.') }}</p></template>
                <template v-else-if="tab === 'tree'"><div v-for="x in tree" :key="x.id" class="branch" :style="{ paddingLeft: Math.min(x.deep, 6) * 1.4 + 'rem' }"><span :class="{ top: !x.deep }">{{ x.name }}</span><small v-if="x.n"> {{ t(`disciples ${x.n}`, `analea ${x.n}`) }}</small></div><p v-if="!tree.length" class="text-secondary mb-0">{{ t('It grows as you give mentors.', 'Utakua kadiri unavyowapa watu walezi.') }}</p></template>
                <template v-else><div v-for="p in page.data.ended.filter((x) => hit(x.mentor, x.disciple))" :key="p.id" class="list-row"><div><b>{{ p.disciple }}</b><div class="small text-secondary">{{ t('walked with ', 'alilelewa na ') }}{{ p.mentor ?? t('a former member', 'aliyekuwa mwanachama') }}</div></div><span class="small">{{ date(p.ended_on) }} · {{ MENTOR_ENDS[p.ended_why]?.() }}</span></div><p v-if="!page.data.ended.length" class="text-secondary mb-0">{{ t('None.', 'Hakuna.') }}</p></template>
            </div></div>
        </template>
        <AppModal v-if="giving" :title="t('A mentor for ', 'Mlezi wa ') + giving.name" @close="giving = null"><form class="d-grid gap-3" @submit.prevent="give"><div><label class="form-label" for="mentor">{{ t('Choose the mentor', 'Chagua mlezi') }}</label><SearchPick id="mentor" v-model="form.data.mentor_id" :options="choices" :find="t('Search a name', 'Tafuta jina')" /><div v-if="form.errors.mentor_id" class="text-danger small mt-1">{{ form.errors.mentor_id }}</div></div><p v-for="w in warn" :key="w" class="warn mb-0">{{ w }}</p><p class="text-secondary mb-0">{{ t('Both are told, and each sees the phone number of the other.', 'Wote wawili watajulishwa, na kila mmoja ataona namba ya simu ya mwenzake.') }}</p><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending || !form.data.mentor_id">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <AppModal v-if="ending" :title="t('End the walk of ', 'Maliza ulezi wa ') + ending.disciple" @close="ending = null"><form class="d-grid gap-3" @submit.prevent="finish"><FormField name="why" :form="end" :label="t('Why', 'Sababu')" :options="options(MENTOR_ENDS).filter((o) => o.value !== 'changed')" /><button class="btn btn-primary" :disabled="end.sending">{{ t('End', 'Maliza') }}</button></form></AppModal>
    </div>
</template>

<style scoped>
.own { display: flex; flex-wrap: wrap; align-items: center; gap: .8rem 1.2rem; background: var(--c-note); border-radius: .8rem; padding: 1rem 1.2rem; } .own > div { flex: 1 1 240px; }
.tabs { display: flex; gap: .4rem; overflow-x: auto; padding-bottom: 4px; } .tabs button { flex: none; min-height: 44px; padding: 0 1rem; border: 1px solid var(--c-line); border-radius: 99px; background: var(--c-card); color: inherit; font-weight: 700; } .tabs [aria-pressed='true'] { background: var(--k-gold); border-color: var(--k-gold); color: var(--k-ink); } i { font-style: normal; margin-left: .4rem; opacity: .75; }
.branch { padding: .4rem 0; border-top: 1px solid var(--bs-border-color); overflow-wrap: anywhere; } .branch:first-child { border-top: 0; } .top { font-weight: 800; } .branch small { color: var(--t-dim); } .warn { background: var(--c-note); border-radius: .5rem; padding: .6rem .8rem; } summary { min-height: 32px; cursor: pointer; }
</style>

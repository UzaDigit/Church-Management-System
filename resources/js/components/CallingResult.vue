<script setup>
import { computed } from 'vue';
import { date, t } from '../i18n';
import { IN } from '../charts';
import HowScored from './HowScored.vue';
import { lang } from '../growth';
/** One finished calling discovery: ranking, two focus cards, what to watch for, SHAPE tags and the 30 days. */
const props = defineProps({ result: Object, categories: Object, tags: Object, leader: Boolean });
const c = (k) => props.categories[k];
const top = computed(() => [props.result.primary, props.result.secondary]);
const score = (k) => props.result.scores.find((s) => s.key === k)?.percent;
// Others with the same score as the second place: the order between them says nothing.
const tied = computed(() => { const s = props.result.scores; return s[2]?.percent === s[1].percent || s[0].percent === s[1].percent ? s.filter((x) => x.percent === (s[2]?.percent === s[1].percent ? s[1].percent : s[0].percent)) : []; });
const names = (group) => (props.result[group] ?? []).map((k) => lang(props.tags[group][k]));
const until = computed(() => { const [y, m, d] = props.result.date.split('-').map(Number); const x = new Date(y, m - 1, d + 30); return `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`; });
const groups = computed(() => [['heart', t('Heart', 'Moyo na mzigo')], ['abilities', t('Abilities', 'Ujuzi')], ['experiences', t('Experiences', 'Uliyopitia')]].filter(([g]) => names(g).length));
</script>

<template>
    <div class="d-grid gap-4 result">
        <section class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('All seven areas', 'Maeneo yote saba') }}</h2>
            <div v-for="s in result.scores" :key="s.key" class="mb-3"><div class="d-flex justify-content-between gap-2"><span :class="{ 'fw-bold': top.includes(s.key) }">{{ lang(c(s.key).title) }} <span v-if="s.key === top[0]" class="badge b-ok">{{ t('First', 'Ya kwanza') }}</span><span v-else-if="s.key === top[1]" class="badge b-wait">{{ t('Second', 'Ya pili') }}</span></span><b class="num">{{ s.percent }}%</b></div><div class="track"><i :style="{ width: s.percent + '%', background: top.includes(s.key) ? IN : '#8fb5af' }"></i></div></div>
            <p v-if="tied.length" class="small mb-0">{{ t('Equal scores: ', 'Alama sawa: ') }}{{ tied.map((s) => lang(c(s.key).title)).join(', ') }}. {{ t('Read them all and ask someone who knows you well which fits best.', 'Soma yote, kisha muulize anayekufahamu vizuri lipi linakufaa zaidi.') }}</p><HowScored kind="calling" /></div></section>

        <div class="row g-4"><div v-for="(k, i) in top" :key="k" class="col-lg-6"><section class="card h-100"><div class="card-body">
            <p class="small text-secondary mb-1">{{ i ? t('Second focus', 'Mkazo wa pili') : t('First focus', 'Mkazo wa kwanza') }} · {{ score(k) }}%</p><h2 class="h3 mb-1">{{ lang(c(k).title) }}</h2><p class="mb-2">{{ lang(c(k).instinct) }}. <span class="small text-secondary">{{ lang(c(k).verse) }}</span></p>
            <h3 class="h5">{{ t('Where to focus', 'Mahali pa kuweka nguvu') }}</h3><ul><li v-for="x in lang(c(k).focus)" :key="x">{{ x }}</li></ul>
            <div class="watch"><h3 class="h5">{{ t('What to watch for', 'Mambo ya kuangalia') }}</h3><ul class="mb-0"><li v-for="x in lang(c(k).watch)" :key="x">{{ x }}</li></ul></div></div></section></div></div>

        <section v-if="groups.length" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Heart, abilities and experiences', 'Moyo, ujuzi na uliyopitia') }}</h2>
            <div v-for="[g, label] in groups" :key="g" class="mb-3"><b>{{ label }}</b><div class="d-flex flex-wrap gap-2 mt-1"><span v-for="n in names(g)" :key="n" class="badge b-plain">{{ n }}</span></div></div>
            <template v-if="!leader"><template v-if="names('heart').length"><h3 class="h5">{{ t('Where to begin', 'Mahali pa kuanzia') }}</h3><p class="mb-1"><b>{{ names('heart').join(', ') }}:</b> {{ lang(c(top[0]).start) }}<template v-if="names('abilities').length">{{ ' ' + t('Use what you can do: ', 'Tumia unachoweza: ') }}{{ names('abilities').join(', ') }}.</template></p></template>
                <p v-if="names('experiences').length" class="mb-0">{{ t('What you have lived through can encourage others. If something still hurts, let someone walk with you first.', 'Uliyopitia yanaweza kuwatia moyo wengine. Kama kuna jambo bado linauma, kubali kwanza mtu atembee nawe.') }}</p></template></div></section>

        <section v-if="!leader" class="days"><p class="small mb-1">{{ t('30 days to confirm, until ', 'Siku 30 za kuthibitisha, hadi ') }}{{ date(until) }}</p><h2 class="h4">{{ t('Confirm it with others', 'Thibitisha pamoja na wengine') }}</h2><p>{{ lang(c(top[0]).confirm) }}</p><p class="mb-0">{{ t('Show this to your leader or mentor, pray together, and try serving in one of the areas above. Calling is confirmed in community, not by a quiz.', 'Mwonyeshe kiongozi au mshauri wako, ombeni pamoja, kisha jaribu kuhudumu kwenye eneo moja hapo juu. Wito huthibitishwa kwenye ushirika, si kwa maswali peke yake.') }}</p></section>
    </div>
</template>

<style scoped>
.track { height: 12px; border-radius: 0 4px 4px 0; background: var(--c-track); } .track i { display: block; height: 100%; border-radius: 0 4px 4px 0; } ul { padding-left: 1.2rem; }
.watch { background: var(--c-note); border-radius: .5rem; padding: .85rem 1rem; } .days { background: var(--k-teal); color: var(--k-cream); border-radius: .75rem; padding: 1.25rem; }
@media print { .result, .card, .row { display: block !important; } .result > * { margin-bottom: .7rem; } .row > div { break-inside: avoid; margin-bottom: .7rem; } .h-100 { height: auto !important; } .track i, .track, .watch, .days { print-color-adjust: exact; -webkit-print-color-adjust: exact; } section { break-inside: avoid; } .d-grid.gap-4 { gap: .7rem !important; } .card-body { padding: .7rem 1rem; } .days { padding: .8rem 1rem; } .mb-3 { margin-bottom: .5rem !important; } li, p { line-height: 1.35; } p { margin-bottom: .4rem; } }
</style>

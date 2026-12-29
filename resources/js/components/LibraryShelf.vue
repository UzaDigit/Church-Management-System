<script setup>
import { computed, ref, watch } from 'vue';
import Icon from './Icon.vue';
import LibraryCover from './LibraryCover.vue';
import ShareLink from './ShareLink.vue';
import { KINDS } from '../labels';
import { KIND_ICON, doing, lessons, titleOf } from '../media';
import { date, t } from '../i18n';
import { columns } from '../fit';
/**
 * The library, the same for visitors and members: the chosen series with its lessons, the other series beside it, then teachings that stand alone.
 * series: [{ id, title, description, picture, items: [{ id, part, title, kind, picture… }] }]; an item is opened by the parent. Slots: tools (series), menu and under (item).
 */
const props = defineProps({ series: Array, items: Array, chosen: Number, marked: Number, few: { type: Number, default: 0 } });
const emit = defineEmits(['choose', 'open']);
const now = computed(() => props.series.find((s) => s.id === props.chosen) ?? props.series[0]);
const pic = (x) => t(x.picture_en || x.picture, x.picture);
const place = (s) => props.series.indexOf(s);
const count = (s) => new Set(s.items.map((r) => r.part)).size;
const kinds = (s) => [...new Set(s.items.map((r) => r.kind))];
const all = ref(false); watch(() => now.value?.id, () => { all.value = false; });
// A lesson that someone shared is never hidden behind "show all".
const rows = computed(() => (props.few && !all.value && !now.value.items.slice(props.few).some((r) => r.id === props.marked) ? now.value.items.slice(0, props.few) : now.value.items));
const words = (r, s) => t(`KDTC library: ${titleOf(r, s)}. Register free to open it:`, `Maktaba ya KDTC: ${titleOf(r, s)}. Jisajili bure ulifungue:`);
const panel = ref(null);
const choose = (s) => { emit('choose', s.id); const box = panel.value?.getBoundingClientRect(); if (box && box.top < 0) panel.value.scrollIntoView({ block: 'start' }); };
</script>

<template>
    <div class="library"><div v-if="now" class="stage" :class="{ alone: series.length < 2 }">
        <section ref="panel" class="screen" :aria-label="now.title"><div class="about"><LibraryCover :src="pic(now)" :tone="place(now)" /><div class="words-in"><h3>{{ now.title }}</h3><p class="meta">{{ lessons(count(now)) }}<template v-if="now.items.length"> <Icon v-for="k in kinds(now)" :key="k" :name="KIND_ICON[k]" /></template></p><p v-if="now.description" class="words">{{ now.description }}</p>
                <div class="do"><button v-if="now.items.length" type="button" class="btn btn-gold" @click="$emit('open', now.items[0])"><Icon :name="KIND_ICON[now.items[0].kind]" class="me-2" />{{ t('Begin with the first lesson', 'Anza na somo la kwanza') }}</button><ShareLink look="btn-outline-light" :to="`/maktaba/${now.id}`" :title="now.title" :text="t(`KDTC teaching series: ${now.title}, ${lessons(count(now))}. See it here:`, `Mfululizo wa mafundisho wa KDTC: ${now.title}, ${lessons(count(now))}. Tazama hapa:`)" /><slot name="tools" :series="now" /></div></div></div>
            <ol v-if="rows.length"><li v-for="(r, i) in rows" :id="`item-${r.id}`" :key="r.id" :class="{ marked: marked === r.id }"><div class="row-in"><button type="button" class="lesson" @click="$emit('open', r)"><b class="n">{{ i && rows[i - 1].part === r.part ? '' : r.part }}</b><span class="sign"><Icon :name="KIND_ICON[r.kind]" :size="20" /></span><span class="what"><b>{{ titleOf(r, now) }}</b><small v-if="r.description && titleOf(r, now) !== r.description">{{ r.description }}</small></span><span class="act">{{ doing(r.kind) }}</span></button><ShareLink bare look="send" :to="`/maktaba/somo/${r.id}`" :title="titleOf(r, now)" :text="words(r, now)" /><slot name="menu" :item="r" /></div><slot name="under" :item="r" /></li></ol>
            <p v-else class="none">{{ t('No lessons yet.', 'Bado hakuna somo.') }}</p>
            <button v-if="few && now.items.length > few && (all || rows.length < now.items.length)" type="button" class="all" @click="all = !all">{{ all ? t('Show fewer', 'Punguza') : t(`Show all ${now.items.length}`, `Onyesha yote ${now.items.length}`) }}</button></section>
        <nav v-if="series.length > 1" class="side" :aria-label="t('Teaching series', 'Mfululizo wa masomo')"><h3>{{ t('Teaching series', 'Mfululizo wa masomo') }}</h3><div class="pick"><button v-for="s in series" :key="s.id" type="button" :class="{ on: s === now }" :aria-pressed="s === now" @click="choose(s)"><LibraryCover :src="pic(s)" :tone="place(s)" /><span><b>{{ s.title }}</b><small>{{ lessons(count(s)) }}</small></span></button></div></nav></div>
        <section v-if="items.length" class="singles"><h3 v-if="now">{{ t('Other teachings', 'Mafundisho mengine') }}</h3><ul :style="{ '--n': Math.max(3, columns(items.length, [4, 3])) }"><li v-for="(r, i) in items" :id="`item-${r.id}`" :key="r.id" :class="{ marked: marked === r.id }"><button type="button" class="single" @click="$emit('open', r)"><LibraryCover :src="pic(r)" :kind="r.kind" :tone="i"><span class="badge-in"><Icon :name="KIND_ICON[r.kind]" />{{ KINDS[r.kind]() }}</span></LibraryCover><span class="what"><b>{{ titleOf(r) }}</b><small v-if="r.series_title">{{ r.series_title }}</small><small>{{ date(r.date) }}</small></span></button><slot name="menu" :item="r" /><div class="under"><ShareLink look="btn-sm btn-outline-primary mt-1" :to="`/maktaba/somo/${r.id}`" :title="titleOf(r)" :text="words(r)" /><slot name="under" :item="r" /></div></li></ul></section></div>
</template>

<style scoped>
.row-in :deep(.send) { flex: none; min-width: 44px; min-height: 44px; padding: 0; color: var(--k-cream); } .row-in :deep(.send:hover), .row-in :deep(.send:focus-visible) { color: var(--k-gold); }
.marked { border-radius: .6rem; box-shadow: inset 0 0 0 3px var(--k-gold); } .singles .marked { padding: .5rem; }
.library { display: grid; gap: 2rem; } h3 { margin: 0; } ol, ul { list-style: none; margin: 0; padding: 0; } button:not(.btn) { color: inherit; font: inherit; text-align: left; } small { display: block; }
.stage { display: grid; gap: 1.4rem; } .screen { background: var(--k-teal); color: var(--k-cream); border-radius: 1rem; padding: 1rem; scroll-margin-top: 150px; min-width: 0; }
.about { display: grid; gap: 1rem; } .words-in { min-width: 0; } .words-in h3 { font-size: clamp(1.6rem, 2.6vw, 2.3rem); line-height: 1.08; overflow-wrap: anywhere; } .meta { display: flex; align-items: center; gap: .55rem; margin: .35rem 0 .6rem; color: var(--k-gold); font-weight: 700; } .words { margin: 0 0 .8rem; line-height: 1.45; color: #dfe9e3; } .do { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; }
ol { margin-top: 1rem; } li .row-in { display: flex; align-items: center; } ol > li { border-top: 1px solid #ffffff26; } .lesson { flex: 1; min-width: 0; display: flex; align-items: center; gap: .8rem; min-height: 64px; padding: .55rem .3rem; border: 0; background: none; border-radius: .5rem; }
.n { width: 1.4em; text-align: center; font-size: 1.35rem; font-weight: 900; color: var(--k-gold); flex: none; } .sign { flex: none; width: 42px; height: 42px; border-radius: 50%; display: grid; place-items: center; background: #ffffff1f; } .what { flex: 1; min-width: 0; line-height: 1.25; overflow-wrap: anywhere; } .screen .what small { color: #c4d5cf; margin-top: .1rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; } .act { flex: none; font-weight: 800; color: var(--k-gold); padding: 0 .4rem; }
.lesson:hover .sign, .lesson:focus-visible .sign { background: var(--k-gold); color: var(--k-ink); } .none { margin: 1rem 0 0; } .all { border: 0; background: none; color: var(--k-gold); font-weight: 800; text-decoration: underline; min-height: 44px; padding: .5rem .3rem 0; } ol :deep(audio) { width: 100%; margin: .2rem 0 .8rem; }
.side { min-width: 0; } .side h3, .singles > h3 { font-size: 1.3rem; margin-bottom: .8rem; } .pick { display: flex; gap: .8rem; overflow-x: auto; scroll-snap-type: x proximity; padding: 4px 4px 10px; margin: 0 -4px; } .pick button { flex: 0 0 44%; scroll-snap-align: start; border: 0; background: none; padding: 0; border-radius: .7rem; } .pick .cover { margin-bottom: .45rem; } .pick b { display: block; line-height: 1.2; overflow-wrap: anywhere; } small { color: var(--t-dim); font-size: .92rem; } .pick .on .cover { outline: 4px solid var(--k-gold); outline-offset: 0; }
.singles ul { display: grid; gap: .4rem; } .singles li { position: relative; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; } .single { min-width: 0; display: grid; grid-template-columns: 132px minmax(0, 1fr); gap: .9rem; align-items: center; padding: .4rem 0; border: 0; background: none; } .single b { font-size: 1.1rem; } .under { grid-column: 1 / -1; } .under :deep(audio) { width: 100%; margin: .2rem 0 .7rem; }
.badge-in { position: absolute; left: .4rem; bottom: .4rem; display: inline-flex; align-items: center; gap: .35rem; background: var(--k-deep); color: #fff; font-size: .82rem; font-weight: 800; border-radius: .35rem; padding: .1rem .45rem; }
@media (max-width: 619px) { .lesson { gap: .6rem; } .act { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); } .row-in { position: relative; } }
@media (min-width: 620px) { .screen { padding: 1.4rem; } .about { grid-template-columns: minmax(0, 5fr) minmax(0, 6fr); gap: 1.6rem; align-items: center; } .pick button { flex-basis: 200px; }
    .singles ul { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.2rem 1.3rem; } .singles li { display: block; } .single { display: block; width: 100%; padding: 0; } .single .cover { margin-bottom: .6rem; } .singles :deep(.more) { position: absolute; right: .3rem; top: .3rem; background: var(--k-deep); color: #fff; border-radius: 50%; } }
@media (min-width: 1100px) { .stage:not(.alone) { grid-template-columns: minmax(0, 1fr) 320px; gap: 2rem; } .pick { flex-direction: column; overflow: hidden auto; max-height: 620px; gap: .3rem; } .pick button { flex: none; display: grid; grid-template-columns: 128px minmax(0, 1fr); gap: .9rem; align-items: center; padding: .5rem; } .pick .cover { margin: 0; } .pick .on { background: var(--c-card); } .pick .on .cover { outline-width: 3px; } .pick button:not(.on):hover { background: #8fb5af2e; } .singles ul { grid-template-columns: repeat(var(--n), minmax(0, 1fr)); } }
</style>

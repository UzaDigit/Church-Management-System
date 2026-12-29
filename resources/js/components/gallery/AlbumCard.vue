<script setup>
import { computed } from 'vue';
import { date, t, tr } from '../../i18n';
/** One event on the wall: its best picture, and a taste of two more beside it. */
const props = defineProps({ album: Object, to: [String, Object], big: Boolean });
const more = computed(() => props.album.few.slice(1));
const SHOWN = { draft: () => t('Not shown yet', 'Bado haijaonyeshwa'), members: () => t('Members only', 'Wanachama tu'), public: () => null };
</script>

<template>
    <RouterLink :to="to" class="album" :class="{ big }">
        <span class="wall" :class="'n' + more.length"><img v-if="album.cover" class="main" :src="big ? album.cover : album.few[0]" alt="" loading="lazy"><span v-else class="none">{{ t('No pictures yet', 'Bado hakuna picha') }}</span><span v-for="(x, i) in more" :key="i" class="part"><img :src="x" alt="" loading="lazy"><b v-if="i === more.length - 1 && album.count > 3">+{{ album.count - 3 }}</b></span></span>
        <span class="words"><small>{{ date(album.held_on) }} · {{ album.count }} {{ t(album.count === 1 ? 'picture' : 'pictures', 'picha') }}</small><strong>{{ tr(album, 'title') }}</strong><span v-if="SHOWN[album.shown_to]()" class="badge" :class="album.shown_to === 'draft' ? 'b-wait' : 'b-plain'">{{ SHOWN[album.shown_to]() }}</span></span>
    </RouterLink>
</template>

<style scoped>
.album { display: flex; flex-direction: column; color: inherit; text-decoration: none; border-radius: 1rem; } .album:focus-visible { outline: 3px solid var(--k-gold); outline-offset: 4px; }
.wall { display: grid; gap: 4px; aspect-ratio: 3 / 2; border-radius: 1rem; overflow: hidden; background: var(--c-soft); } .wall.n1 { grid-template-columns: 2fr 1fr; } .wall.n2 { grid-template: repeat(2, minmax(0, 1fr)) / 2fr 1fr; } .n2 .main { grid-row: 1 / 3; } .wall > * { min-width: 0; min-height: 0; } .wall img { display: block; width: 100%; height: 100%; object-fit: cover; min-height: 0; } .part { position: relative; overflow: hidden; } .part img { position: absolute; inset: 0; } .part b { position: absolute; inset: 0; display: grid; place-items: center; background: #0f2329a8; color: #fff; font-size: 1.5rem; }
.none { display: grid; place-items: center; color: var(--t-dim); padding: 1rem; text-align: center; } .main { transition: opacity .2s; } @media (hover: hover) { .album:hover .main { opacity: .88; } .album:hover strong { text-decoration: underline; text-underline-offset: 4px; } }
.words { display: grid; justify-items: start; gap: .15rem; padding: .7rem .2rem 0; } .words small { color: var(--t-act); font-weight: 700; font-size: 1rem; } strong { font-size: 1.3rem; line-height: 1.2; }
@media (min-width: 860px) { .big { flex-direction: row; gap: 2rem; align-items: center; } .big .wall { flex: 0 0 64%; } .big .words { padding: 0; } .big strong { font-size: 2.2rem; line-height: 1.08; } }
</style>

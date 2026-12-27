<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Icon from './Icon.vue';
import { locale, named, t } from '../i18n';
/** The pictures of the lessons, large: in Swahili and English, one after the other, to look at and to download. */
const props = defineProps({ of: Object, start: Number });
defineEmits(['close']);
const rows = computed(() => props.of.weeks.filter((w) => w.picture));
const at = ref(Math.max(0, rows.value.findIndex((w) => w.week === props.start)));
const lang = ref(locale.lang); const w = computed(() => rows.value[at.value]);
const own = computed(() => w.value.own_picture);
const src = (x, l, large = false) => (x.own_picture ? x.picture : large ? `/weeks/large/${l}-${x.week}.jpg` : l === 'en' ? x.picture_en : x.picture);
const title = computed(() => w.value[`title_${lang.value}`]); const part = (n, l) => (props.of.kind === 'journey' ? (l === 'en' ? `Week ${n}` : `Wiki ${n}`) : l === 'en' ? `Lesson ${n}` : `Somo ${n}`);
const file = computed(() => `KDTC ${part(w.value.week, lang.value)} ${title.value.replace(/[^\p{L}\p{N} ]/gu, '')}.jpg`);
const move = (d) => { at.value = (at.value + d + rows.value.length) % rows.value.length; };
const keys = (e) => { if (e.key === 'ArrowRight') move(1); else if (e.key === 'ArrowLeft') move(-1); };
onMounted(() => addEventListener('keydown', keys)); onBeforeUnmount(() => removeEventListener('keydown', keys));
const ready = computed(() => rows.value.some((x) => !x.own_picture));
let x0 = null; const down = (e) => { x0 = e.touches[0].clientX; }; const up = (e) => { const d = e.changedTouches[0].clientX - x0; if (Math.abs(d) > 45) move(d < 0 ? 1 : -1); };
</script>

<template>
    <AppModal wide :title="t('Pictures: ', 'Picha za: ') + named(of)" @close="$emit('close')"><div class="d-grid gap-3">
        <div v-if="!own" class="langs" role="group" :aria-label="t('Language of the picture', 'Lugha ya picha')"><button type="button" :aria-pressed="lang === 'sw'" @click="lang = 'sw'">Kiswahili</button><button type="button" :aria-pressed="lang === 'en'" @click="lang = 'en'">English</button></div>
        <div class="stage" @touchstart.passive="down" @touchend.passive="up"><img :key="src(w, lang, true)" :src="src(w, lang, true)" :alt="title" width="1280" height="720"><button v-if="rows.length > 1" type="button" class="go left" :aria-label="t('Previous', 'Iliyotangulia')" @click="move(-1)">‹</button><button v-if="rows.length > 1" type="button" class="go right" :aria-label="t('Next', 'Inayofuata')" @click="move(1)">›</button></div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><div><b class="fs-5">{{ part(w.week, lang) }}: {{ title }}</b><div v-if="own" class="small text-secondary">{{ t('Your own picture: the same in both languages. Remove it to bring back the KDTC one.', 'Hii ni picha uliyoweka mwenyewe: ni moja kwa lugha zote mbili. Ukiiondoa, ya KDTC itarudi.') }}</div></div><a class="btn btn-primary" :href="src(w, lang, true)" :download="file"><Icon name="download" class="me-2" />{{ t('Download this one', 'Pakua picha hii') }}</a></div>
        <div class="strip"><button v-for="(x, i) in rows" :key="x.week" type="button" :aria-pressed="i === at" :aria-label="part(x.week, lang)" @click="at = i"><img :src="src(x, lang)" alt="" loading="lazy"><span>{{ x.week }}</span></button></div>
        <div v-if="ready && of.kind === 'journey'" class="all"><b>{{ t('All 10 together (1280 × 720)', 'Zote 10 kwa pamoja (1280 × 720)') }}</b><div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-outline-primary" href="/weeks/KDTC-kiswahili.zip" download>Kiswahili</a><a class="btn btn-sm btn-outline-primary" href="/weeks/KDTC-english.zip" download>English</a></div></div></div></AppModal>
</template>

<style scoped>
.langs { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; padding: 4px; border-radius: .7rem; background: var(--c-soft); width: 100%; max-width: 340px; } .langs button { min-height: 44px; border: 0; border-radius: .5rem; background: none; color: inherit; font-weight: 800; } .langs [aria-pressed='true'] { background: var(--k-gold); color: var(--k-ink); }
.stage { position: relative; } .stage img { display: block; width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: contain; background: var(--k-deep); border-radius: .8rem; } .go { position: absolute; bottom: .6rem; width: 46px; height: 46px; border: 0; border-radius: 50%; background: #0c1f26cc; color: #fff; font-size: 1.9rem; line-height: 1; padding-bottom: 5px; } .left { right: calc(.6rem + 54px); } .right { right: .6rem; }
.strip { display: flex; gap: .5rem; overflow-x: auto; padding: 4px; margin: 0 -4px; min-width: 0; } .strip button { position: relative; flex: 0 0 104px; padding: 0; border: 0; border-radius: .45rem; background: none; } .strip img { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .45rem; } .strip span { position: absolute; right: 4px; bottom: 4px; min-width: 20px; padding: 0 5px; border-radius: .3rem; background: #0c1f26cc; color: #fff; font-size: .8rem; font-weight: 800; text-align: center; } .strip [aria-pressed='true'] { outline: 3px solid var(--k-gold); }
.d-grid { grid-template-columns: minmax(0, 1fr); } .all { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .6rem 1rem; padding: .8rem 1rem; border-radius: .6rem; background: var(--c-soft); } @media (min-width: 992px) { .strip button { flex: 1 1 0; } }
</style>

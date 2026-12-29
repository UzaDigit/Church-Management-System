<script setup>
import { computed } from 'vue';
import { usePage } from '../../store';
import { t } from '../../i18n';
import AlbumCard from './AlbumCard.vue';
/** The latest events in pictures, on the first page of the website. Nothing is shown until there is an album. */
const page = usePage('public/gallery', { albums: [] });
const latest = computed(() => page.data.albums.filter((a) => a.shown_to === 'public').slice(0, 3));
</script>

<template>
    <section v-if="latest.length" id="gallery" class="band"><div class="container-xl"><div class="top"><h2>{{ t('Our events in pictures', 'Matukio yetu kwa picha') }}</h2><RouterLink class="btn btn-outline-primary" to="/gallery">{{ t('See all the pictures', 'Ona picha zote') }}</RouterLink></div>
        <div class="grid" :class="'k' + latest.length"><AlbumCard v-for="a in latest" :key="a.id" :album="a" :to="`/gallery/${a.id}`" :big="latest.length === 1" /></div></div></section>
</template>

<style scoped>
.band { padding: clamp(34px, 3.6vw, 54px) 0; } .top { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .8rem; margin-bottom: 1.25rem; } h2 { font-size: clamp(32px, 4vw, 46px); margin: 0; }
.grid { display: grid; gap: 1.6rem; } @media (min-width: 720px) { .k2, .k3 { grid-template-columns: repeat(2, minmax(0, 1fr)); } } @media (min-width: 992px) { .k3 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
</style>

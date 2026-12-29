<script setup>
import { t } from '../i18n';
/** Plays an uploaded video, or a YouTube or Google Drive link. No button leads out to YouTube; the links inside YouTube's own player are theirs, and their terms do not allow hiding them. */
defineProps({ item: Object });
defineEmits(['close']);
</script>

<template>
    <AppModal :title="item.title" @close="$emit('close')"><div class="screen"><iframe v-if="item.youtube" :src="`https://www.youtube-nocookie.com/embed/${item.youtube}?autoplay=1&rel=0`" :title="item.title" referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe><iframe v-else-if="item.drive" :src="`https://drive.google.com/file/d/${item.drive}/preview`" :title="item.title" allow="autoplay; fullscreen" allowfullscreen></iframe><video v-else :src="item.file" controls controlslist="nodownload" autoplay playsinline @contextmenu.prevent></video></div><p v-if="item.description" class="words mt-3 mb-0">{{ item.description }}</p><a v-if="item.drive && item.kind === 'video'" class="btn btn-sm btn-outline-primary mt-3" :href="item.url" target="_blank" rel="noopener noreferrer">{{ t('Open in Google Drive', 'Fungua Google Drive') }}</a></AppModal>
</template>

<style scoped>.screen { aspect-ratio: 16 / 9; background: #000; border-radius: .5rem; overflow: hidden; } .screen iframe, .screen video { width: 100%; height: 100%; border: 0; display: block; }</style>

<script setup>
import { ref } from 'vue';
import { KINDS } from '../labels';
import { t } from '../i18n';
import MediaPlayer from './MediaPlayer.vue';
import Listen from './Listen.vue';
import Reader from './Reader.vue';
/** The materials of one class week, or of one part of a series, in a short list. */
defineProps({ items: Array, canRemove: Boolean, manage: Boolean });
defineEmits(['remove', 'edit']);
const watching = ref(null); const reading = ref(null);
const poster = (r) => r.thumb ?? (r.youtube ? `https://i.ytimg.com/vi/${r.youtube}/hqdefault.jpg` : null);
const plays = (r) => r.youtube || r.drive || (r.file && r.kind === 'video');
</script>

<template>
    <div><div v-for="r in items" :key="r.id" class="item">
        <button v-if="plays(r)" type="button" class="shot" :aria-label="t('Play ', 'Cheza ') + r.title" @click="watching = r"><img v-if="poster(r)" :src="poster(r)" alt="" loading="lazy"><svg viewBox="0 0 68 68" aria-hidden="true"><circle cx="34" cy="34" r="33" fill="#142E36" fill-opacity=".85" /><path d="M27 20l23 14-23 14z" fill="#E9B44C" /></svg></button><img v-else-if="r.thumb" :src="r.thumb" alt="" class="shot" loading="lazy">
        <div class="text"><b>{{ r.title }}</b> <span class="badge b-plain">{{ KINDS[r.kind]() }}</span><p v-if="r.description" class="small words mb-0">{{ r.description }}</p>
            <Listen v-if="r.kind === 'audio' && r.file" :src="r.file" class="w-100 mt-2" />
            <div class="d-flex flex-wrap gap-2 mt-2"><button v-if="plays(r)" type="button" class="btn btn-sm btn-primary" @click="watching = r">{{ r.kind === 'video' ? t('Watch', 'Tazama') : t('Open', 'Fungua') }}</button><button v-else-if="r.file && r.kind !== 'audio'" type="button" class="btn btn-sm btn-primary" @click="reading = r">{{ t('Read', 'Soma') }}</button><a v-else-if="r.url" class="btn btn-sm btn-primary" :href="r.url" target="_blank" rel="noopener noreferrer">{{ t('Open', 'Fungua') }}</a><button v-if="manage && r.can_delete" type="button" class="btn btn-sm btn-outline-primary" @click="$emit('edit', r)">{{ t('Edit', 'Hariri') }}</button><button v-if="canRemove || (manage && r.can_delete)" type="button" class="btn btn-sm btn-outline-danger" @click="$emit('remove', r)">{{ t('Remove', 'Ondoa') }}</button></div></div>
    </div><MediaPlayer v-if="watching" :item="watching" @close="watching = null" /><Reader v-if="reading" :item="reading" @close="reading = null" /></div>
</template>

<style scoped>
.item { display: flex; gap: .85rem; padding: .75rem 0; border-top: 1px solid var(--bs-border-color); } .text { flex: 1; min-width: 0; }
.shot { position: relative; flex: none; width: 112px; aspect-ratio: 16 / 9; padding: 0; border: 0; border-radius: .5rem; background: var(--k-teal); object-fit: cover; overflow: hidden; align-self: flex-start; } .shot img { width: 100%; height: 100%; object-fit: cover; } .shot svg { position: absolute; inset: 0; margin: auto; width: 38px; }
</style>

<script setup>
import { computed, ref } from 'vue';
import { act, ask, can, usePage } from '../store';
import { KINDS } from '../labels';
import { date, t } from '../i18n';
import { shrink, thumbSize } from '../pictures';
import MaterialForm from '../components/MaterialForm.vue';
import MediaPlayer from '../components/MediaPlayer.vue';
const page = usePage('library', { items: [], uploads: null });
const open = ref(false); const q = ref(''); const kind = ref(''); const watching = ref(null);
const rows = computed(() => page.data.items.filter((r) => (!kind.value || r.kind === kind.value) && [r.title, r.description, r.file_name].join(' ').toLowerCase().includes(q.value.toLowerCase())));
const videos = computed(() => rows.value.filter((r) => r.kind === 'video')); const others = computed(() => rows.value.filter((r) => r.kind !== 'video'));
const tabs = computed(() => [['', t('All', 'Zote')], ...Object.entries(KINDS).filter(([k]) => page.data.items.some((r) => r.kind === k)).map(([k, l]) => [k, l()])]);
const size = (n) => (n >= 1048576 ? `${(n / 1048576).toFixed(n > 10485760 ? 0 : 1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);
const poster = (r) => r.thumb ?? (r.youtube ? `https://i.ytimg.com/vi/${r.youtube}/hqdefault.jpg` : null);
const canWatch = (r) => r.youtube || r.drive || r.file;

const replace = async (e, r) => { const f = e.target.files[0]; e.target.value = ''; const x = f && await shrink(f); if (x) { await act('PUT', `library/${r.id}/thumb`, { thumb: x }); page.reload(); } };

const remove = async (r) => { if (await ask(t('Remove this from the library? An uploaded file is deleted.', 'Uondoe hii kwenye maktaba? Faili lililopakiwa litafutwa.'))) { await act('DELETE', `library/${r.id}`); page.reload(); } };
</script>

<template>
    <div class="d-grid gap-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Library', 'Maktaba') }}</h1><button v-if="can.library" class="btn btn-primary" :disabled="!page.ready" @click="open = true">{{ t('Add to library', 'Ongeza kwenye maktaba') }}</button></div>
        <input v-model="q" type="search" class="form-control" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Search the library', 'Tafuta kwenye maktaba')">
        <div v-if="tabs.length > 2" class="d-flex flex-wrap gap-2"><button v-for="[k, label] in tabs" :key="k" class="btn btn-sm" :class="kind === k ? 'btn-dark' : 'btn-outline-primary'" @click="kind = k">{{ label }}</button></div>
        <p v-if="page.data.items.some((r) => r.can_delete)" class="small text-secondary mb-0">{{ thumbSize() }}</p>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <div v-if="videos.length" class="films"><article v-for="r in videos" :key="r.id" class="card">
            <component :is="canWatch(r) ? 'button' : 'a'" class="shot" :type="canWatch(r) ? 'button' : null" :href="canWatch(r) ? null : r.url" :target="canWatch(r) ? null : '_blank'" rel="noopener noreferrer" :aria-label="t('Play ', 'Cheza ') + r.title" @click="canWatch(r) && (watching = r)"><img v-if="poster(r)" :src="poster(r)" alt="" loading="lazy"><svg viewBox="0 0 68 68" aria-hidden="true"><circle cx="34" cy="34" r="33" fill="#142E36" fill-opacity=".85" /><path d="M27 20l23 14-23 14z" fill="#E9B44C" /></svg></component>
            <div class="card-body"><h2 class="h5 mb-1">{{ r.title }}</h2><div class="small text-secondary">{{ [t('Uploaded ', 'Imepakiwa ') + date(r.date), r.file_size && size(r.file_size), r.youtube && 'YouTube'].filter(Boolean).join(' · ') }}</div><p v-if="r.description" class="small words mb-0 mt-1">{{ r.description }}</p><div v-if="r.can_delete" class="d-flex flex-wrap gap-2 mt-2"><label v-if="r.can_delete" class="btn btn-sm btn-outline-primary">{{ r.thumb ? t('Change thumbnail', 'Badili picha') : t('Add thumbnail', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="replace($event, r)"></label><button class="btn btn-sm btn-outline-danger" @click="remove(r)">{{ t('Remove', 'Ondoa') }}</button></div></div></article></div>

        <div v-if="others.length || (page.ready && !rows.length)" class="card"><div class="card-body"><div v-for="r in others" :key="r.id" class="list-row"><div :class="{ pictured: r.thumb }"><img v-if="r.thumb" :src="r.thumb" alt="" loading="lazy"><div><b>{{ r.title }}</b> <span class="badge b-plain">{{ KINDS[r.kind]() }}</span><div class="small text-secondary">{{ [t('Uploaded ', 'Imepakiwa ') + date(r.date), r.file_name, r.file_size && size(r.file_size)].filter(Boolean).join(' · ') }}</div><p v-if="r.description" class="small words mb-0">{{ r.description }}</p><audio v-if="r.kind === 'audio' && r.file" :src="r.file" controls preload="none" class="w-100 mt-2"></audio></div></div>
            <div class="d-flex flex-wrap gap-2"><a v-if="r.file" class="btn btn-sm" :class="r.kind === 'audio' ? 'btn-outline-primary' : 'btn-primary'" :href="r.kind === 'audio' ? r.file + '?save=1' : r.file" target="_blank" rel="noopener">{{ r.kind === 'audio' ? t('Download', 'Pakua') : t('Open', 'Fungua') }}</a><button v-else-if="r.drive" class="btn btn-sm btn-primary" @click="watching = r">{{ t('Open', 'Fungua') }}</button><a v-else class="btn btn-sm btn-primary" :href="r.url" target="_blank" rel="noopener noreferrer">{{ t('Open', 'Fungua') }}</a><label v-if="r.can_delete" class="btn btn-sm btn-outline-primary">{{ r.thumb ? t('Change thumbnail', 'Badili picha') : t('Add thumbnail', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="replace($event, r)"></label><button v-if="r.can_delete" class="btn btn-sm btn-outline-danger" @click="remove(r)">{{ t('Remove', 'Ondoa') }}</button></div></div>
            <p v-if="page.ready && !rows.length" class="text-secondary mb-0">{{ page.data.items.length ? t('Nothing matches.', 'Hakuna kinacholingana.') : t('Nothing here yet. Leaders can add videos, audio, documents and links.', 'Bado hakuna kitu. Viongozi wanaweza kuongeza video, sauti, hati na viungo.') }}</p></div></div>

        <MediaPlayer v-if="watching" :item="watching" @close="watching = null" />

        <MaterialForm v-if="open" :uploads="page.data.uploads" @close="open = false" @saved="open = false; page.reload()" />
    </div>
</template>

<style scoped>
.films { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 270px), 1fr)); gap: 1rem; } .films .card { overflow: hidden; }
.shot { position: relative; display: block; width: 100%; aspect-ratio: 16 / 9; padding: 0; border: 0; background: var(--k-teal); overflow: hidden; } .shot img { width: 100%; height: 100%; object-fit: cover; } .shot svg { position: absolute; inset: 0; margin: auto; width: 62px; height: 62px; }
.pictured { display: flex; gap: .85rem; align-items: flex-start; } .pictured > div { flex: 1; min-width: 0; } .pictured > img { width: 112px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .5rem; flex: none; }
</style>

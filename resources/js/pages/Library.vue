<script setup>
import { computed, ref } from 'vue';
import { act, ask, can, useForm, usePage } from '../store';
import { KINDS } from '../labels';
import { t } from '../i18n';
import { shrink, thumbSize } from '../pictures';
import { useRoute, useRouter } from 'vue-router';
import Icon from '../components/Icon.vue';
import LibraryShelf from '../components/LibraryShelf.vue';
import PictureStudio from '../components/PictureStudio.vue';
import MoreMenu from '../components/MoreMenu.vue';
import { KIND_ICON } from '../media';
import MediaEdit from '../components/MediaEdit.vue';
import MaterialForm from '../components/MaterialForm.vue';
import MediaPlayer from '../components/MediaPlayer.vue';
import Listen from '../components/Listen.vue';
import Reader from '../components/Reader.vue';
const page = usePage('library', { items: [], series: [], uploads: null });
const open = ref(false); const q = ref(''); const kind = ref(''); const watching = ref(null); const listening = ref(null); const reading = ref(null);
const route = useRoute(); const router = useRouter();
const tabs = computed(() => [['', t('All', 'Zote')], ...Object.entries(KINDS).filter(([k]) => page.data.items.some((r) => r.kind === k)).map(([k, l]) => [k, l()])]);
const ready = computed(() => page.data.items.map((r) => ({ ...r, picture: r.thumb ?? (r.youtube ? `https://i.ytimg.com/vi/${r.youtube}/hqdefault.jpg` : null), picture_en: r.thumb_en })));
const series = computed(() => page.data.series.map((s) => { const items = ready.value.filter((r) => r.series_id === s.id).sort((a, b) => a.part - b.part || a.id - b.id); return { ...s, items, picture: s.picture ?? items.find((r) => r.picture)?.picture ?? null, picture_en: s.picture ? s.picture_en : items.find((r) => r.picture)?.picture_en ?? null, own: s.picture }; }).filter((s) => s.items.length || s.can_edit));
const alone = computed(() => ready.value.filter((r) => !r.series_id || !series.value.some((s) => s.id === r.series_id)));
const current = computed(() => series.value.find((s) => s.id === Number(route.query.series)) ?? series.value[0]);
const enter = (id) => router.replace({ query: id ? { series: id } : {} });
// Searching looks at everything at once, inside the series too.
const looking = computed(() => !!(q.value.trim() || kind.value));
const found = computed(() => ready.value.filter((r) => !kind.value || r.kind === kind.value).map((r) => ({ ...r, series_title: series.value.find((s) => s.id === r.series_id)?.title })).filter((r) => [r.title, r.description, r.file_name, r.series_title].join(' ').toLowerCase().includes(q.value.trim().toLowerCase())));
const start = (r) => {
    if (r.kind === 'audio' && r.file) listening.value = listening.value === r.id ? null : r.id;
    else if (r.youtube || r.drive || (r.file && r.kind === 'video')) { listening.value = null; watching.value = r; }
    else if (r.file) { listening.value = null; reading.value = r; }
    else window.open(r.url, '_blank', 'noopener');
};
const adding = (inside) => { into.value = inside ? current.value?.id ?? null : null; open.value = true; }; const into = ref(null);
const studio = ref(null); const changing = ref(null); const editing = ref(null); const about = useForm({ title: '', description: '', thumb: null });
const openAbout = (s) => { about.reset({ title: s.title, description: s.description, thumb: null }); editing.value = s; };
const chooseCover = async (e) => { const f = e.target.files[0]; e.target.value = ''; if (f) about.data.thumb = (await shrink(f)) ?? about.data.thumb; };
const saveAbout = async () => { if (await about.send('PUT', `library/series/${editing.value.id}`)) { editing.value = null; page.reload(); } };
const dropSeries = async (s, all = false) => {
    const n = s.items?.length ?? 0;
    const words = all && n ? t(`Delete the series "${s.title}" and its ${n} ${n === 1 ? 'lesson' : 'lessons'}? Uploaded files are deleted and cannot be brought back.`, `Ufute mfululizo "${s.title}" pamoja na masomo yake ${n}? Mafaili yaliyopakiwa yatafutwa na hayawezi kurudishwa.`) : n ? t(`Delete the series "${s.title}"? Its lessons stay in the library, each standing alone.`, `Ufute mfululizo "${s.title}"? Masomo yake yatabaki kwenye maktaba, kila moja peke yake.`) : t(`Delete the series "${s.title}"? It has no lessons.`, `Ufute mfululizo "${s.title}"? Hauna masomo.`);
    if (await ask(words)) { editing.value = null; await act('DELETE', `library/series/${s.id}${all ? '?items=1' : ''}`); enter(null); page.reload(); }
};


const remove = async (r) => { if (await ask(t('Remove this from the library? An uploaded file is deleted.', 'Uondoe hii kwenye maktaba? Faili lililopakiwa litafutwa.'))) { await act('DELETE', `library/${r.id}`); page.reload(); } };
</script>

<template>
    <div class="d-grid gap-3 gap-lg-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h1 class="mb-0">{{ t('Library', 'Maktaba') }}</h1><button v-if="can.library" class="btn btn-primary" :disabled="!page.ready" @click="adding(false)">+ {{ t('Add a teaching', 'Ongeza fundisho') }}</button></div>
        <div v-if="page.data.items.length" class="find"><input v-model="q" type="search" class="form-control" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Search every teaching', 'Tafuta fundisho lolote')"><div v-if="tabs.length > 2" class="kinds" role="group" :aria-label="t('Type', 'Aina')"><button v-for="[k, label] in tabs" :key="k" type="button" :aria-pressed="kind === k" @click="kind = k"><Icon v-if="k" :name="KIND_ICON[k]" />{{ label }}</button></div></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <LibraryShelf v-if="page.data.items.length || series.length" :series="looking ? [] : series" :items="looking ? found : alone" :chosen="current?.id" @choose="enter" @open="start">
            <template #tools="{ series: s }"><MoreMenu v-if="can.library || s.can_edit" :about="s.title"><button v-if="can.library" type="button" @click="adding(true)">{{ t('Add a lesson here', 'Ongeza somo hapa') }}</button><button v-if="s.can_edit" type="button" @click="studio = { item: { ...s, picture: s.own }, isSeries: true }">{{ s.own ? t('Picture: view, download, change', 'Picha: ona, pakua, badili') : t('Make a picture', 'Tengeneza picha') }}</button><button v-if="s.can_edit" type="button" @click="openAbout(s)">{{ t('Name and words', 'Jina na maelezo') }}</button><button v-if="s.can_edit && s.items.length" type="button" class="bad" @click="dropSeries(s)">{{ t('Delete the series, keep its lessons', 'Futa mfululizo, bakiza masomo') }}</button><button v-if="s.can_edit" type="button" class="bad" @click="dropSeries(s, true)">{{ s.items.length ? t('Delete the series and its lessons', 'Futa mfululizo na masomo yake') : t('Delete the series', 'Futa mfululizo') }}</button></MoreMenu></template>
            <template #menu="{ item: r }"><MoreMenu v-if="r.can_delete" :about="r.title"><button type="button" @click="changing = r">{{ t('Edit the words', 'Hariri maneno') }}</button><button type="button" @click="studio = { item: { ...r, picture: r.thumb }, series: series.find((s) => s.id === r.series_id) }">{{ r.thumb ? t('Picture: view, download, change', 'Picha: ona, pakua, badili') : t('Make a picture', 'Tengeneza picha') }}</button><button type="button" class="bad" @click="remove(r)">{{ t('Remove', 'Ondoa') }}</button></MoreMenu></template>
            <template #under="{ item: r }"><Listen v-if="listening === r.id" :src="r.file" auto /></template></LibraryShelf>
        <p v-if="page.ready && (looking ? !found.length : !page.data.items.length && !series.length)" class="text-secondary mb-0">{{ looking ? t('Nothing matches. Try another word.', 'Hakuna kinacholingana. Jaribu neno lingine.') : t('Nothing here yet. Leaders can add videos, audio, documents and links.', 'Bado hakuna kitu. Viongozi wanaweza kuongeza video, sauti, hati na viungo.') }}</p>
        <PictureStudio v-if="studio" v-bind="studio" @close="studio = null" @saved="studio = null; page.reload()" />
        <MediaPlayer v-if="watching" :item="watching" @close="watching = null" />
        <Reader v-if="reading" :item="reading" @close="reading = null" />

        <MediaEdit v-if="changing" :item="changing" :series="page.data.series" :items="page.data.items" @close="changing = null" @saved="changing = null; page.reload()" />
        <AppModal v-if="editing" :title="t('Edit the series', 'Hariri mfululizo')" @close="editing = null"><form class="d-grid gap-3" @submit.prevent="saveAbout"><FormField name="title" :form="about" :label="t('Name of the series', 'Jina la mfululizo')" maxlength="120" required /><FormField name="description" type="textarea" :form="about" :label="t('What it teaches', 'Unafundisha nini')" maxlength="600" />
            <div><label class="form-label" for="cover">{{ t('Picture of the series', 'Picha ya mfululizo') }}</label><img v-if="about.data.thumb || editing.picture" :src="about.data.thumb ?? editing.picture" class="cover mb-2" alt=""><input id="cover" type="file" accept="image/*" class="form-control" @change="chooseCover"><div class="form-text">{{ thumbSize() }}</div><div v-if="about.errors.thumb" class="text-danger small">{{ about.errors.thumb }}</div></div>
            <p v-if="about.problem" class="text-danger mb-0">{{ about.problem }}</p><button class="btn btn-primary" :disabled="about.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <MaterialForm v-if="open" :uploads="page.data.uploads" :series="page.data.series" :items="page.data.items" :in-series="into ?? undefined" @close="open = false" @saved="open = false; page.reload()" />
    </div>
</template>

<style scoped>
.find { display: grid; gap: .7rem; } .kinds { display: flex; gap: .3rem; overflow-x: auto; } .kinds button { flex: 1 0 auto; display: inline-flex; align-items: center; justify-content: center; gap: .45rem; min-height: 46px; padding: 0 1rem; border: 0; border-radius: 99px; background: var(--c-soft); color: var(--t-deep); font-weight: 700; } .kinds [aria-pressed='true'] { background: var(--k-gold); color: var(--k-ink); }
@media (min-width: 900px) { .find { grid-template-columns: minmax(0, 1fr) auto; align-items: center; } }
.cover { width: 100%; max-width: 240px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .5rem; display: block; }
</style>

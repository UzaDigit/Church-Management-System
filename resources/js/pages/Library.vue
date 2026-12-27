<script setup>
import { computed, ref } from 'vue';
import { act, ask, can, useForm, usePage } from '../store';
import { KINDS } from '../labels';
import { date, t } from '../i18n';
import { shrink, thumbSize } from '../pictures';
import { useRoute, useRouter } from 'vue-router';
import MaterialList from '../components/MaterialList.vue';
import MediaEdit from '../components/MediaEdit.vue';
import MaterialForm from '../components/MaterialForm.vue';
import MediaPlayer from '../components/MediaPlayer.vue';
const page = usePage('library', { items: [], series: [], uploads: null });
const open = ref(false); const q = ref(''); const kind = ref(''); const watching = ref(null);
const match = (r, more = '') => (!kind.value || r.kind === kind.value) && [r.title, r.description, r.file_name, more].join(' ').toLowerCase().includes(q.value.toLowerCase());
const rows = computed(() => page.data.items.filter((r) => !r.series_id && match(r)));
const videos = computed(() => rows.value.filter((r) => r.kind === 'video')); const others = computed(() => rows.value.filter((r) => r.kind !== 'video'));
const tabs = computed(() => [['', t('All', 'Zote')], ...Object.entries(KINDS).filter(([k]) => page.data.items.some((r) => r.kind === k)).map(([k, l]) => [k, l()])]);
const size = (n) => (n >= 1048576 ? `${(n / 1048576).toFixed(n > 10485760 ? 0 : 1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);
const poster = (r) => r.thumb ?? (r.youtube ? `https://i.ytimg.com/vi/${r.youtube}/hqdefault.jpg` : null);
const canWatch = (r) => r.youtube || r.drive || r.file;

// ---- series
const route = useRoute(); const router = useRouter();
const partsOf = (id) => { const parts = new Map(); for (const r of page.data.items.filter((x) => x.series_id === id).sort((a, b) => a.part - b.part || a.id - b.id)) parts.set(r.part, [...(parts.get(r.part) ?? []), r]); return [...parts].map(([part, items]) => ({ part, items })); };
const all = computed(() => page.data.series.map((s) => { const parts = partsOf(s.id); const items = parts.flatMap((p) => p.items); return { ...s, parts, kinds: [...new Set(items.map((r) => r.kind))], cover: s.picture ?? items.map(poster).find(Boolean) ?? null, shown: items.some((r) => match(r, `${s.title} ${s.description ?? ''}`)) }; }));
const shelf = computed(() => all.value.filter((s) => s.shown || (s.can_edit && !s.parts.length && !kind.value && !q.value)));
const current = computed(() => all.value.find((s) => s.id === Number(route.query.series)));
const enter = (id) => router.push({ query: id ? { series: id } : {} });
const count = (s) => t(s.parts.length === 1 ? '1 lesson' : `${s.parts.length} lessons`, `Masomo ${s.parts.length}`);
const changing = ref(null); const editing = ref(null); const about = useForm({ title: '', description: '', thumb: null });
const openAbout = (s) => { about.reset({ title: s.title, description: s.description, thumb: null }); editing.value = s; };
const chooseCover = async (e) => { const f = e.target.files[0]; e.target.value = ''; if (f) about.data.thumb = (await shrink(f)) ?? about.data.thumb; };
const saveAbout = async () => { if (await about.send('PUT', `library/series/${editing.value.id}`)) { editing.value = null; page.reload(); } };
const dropSeries = async (s) => { if (await ask(t(`Remove the series "${s.title}"? Its lessons stay in the library, each standing alone.`, `Uondoe mfululizo "${s.title}"? Masomo yake yatabaki kwenye maktaba, kila moja peke yake.`))) { editing.value = null; await act('DELETE', `library/series/${s.id}`); enter(null); page.reload(); } };

const replace = async (e, r) => { const f = e.target.files[0]; e.target.value = ''; const x = f && await shrink(f); if (x) { await act('PUT', `library/${r.id}/thumb`, { thumb: x }); page.reload(); } };

const remove = async (r) => { if (await ask(t('Remove this from the library? An uploaded file is deleted.', 'Uondoe hii kwenye maktaba? Faili lililopakiwa litafutwa.'))) { await act('DELETE', `library/${r.id}`); page.reload(); } };
</script>

<template>
    <div class="d-grid gap-3">
        <template v-if="current">
            <div><button class="btn btn-sm btn-outline-primary" @click="enter(null)">← {{ t('Back to the library', 'Rudi Maktaba') }}</button></div>
            <header class="top"><img v-if="current.cover" :src="current.cover" alt=""><div><h1 class="mb-1">{{ current.title }}</h1><b class="many">{{ count(current) }}</b><p v-if="current.description" class="words mt-2 mb-0">{{ current.description }}</p>
                <div v-if="can.library || current.can_edit" class="d-flex flex-wrap gap-2 mt-3"><button v-if="can.library" class="btn btn-primary" @click="open = true">{{ t('Add a part', 'Ongeza sehemu') }}</button><button v-if="current.can_edit" class="btn btn-outline-primary" @click="openAbout(current)">{{ t('Edit the series', 'Hariri mfululizo') }}</button></div></div></header>
            <section v-for="p in current.parts" :key="p.part" class="card part"><div class="card-body"><b class="no">{{ p.part }}</b><div class="grow"><div class="small text-secondary">{{ t(`Part ${p.part}`, `Sehemu ya ${p.part}`) }} · {{ date(p.items[0].date) }}</div><MaterialList :items="p.items" manage @edit="changing = $event" @remove="remove" /></div></div></section>
            <p v-if="!current.parts.length" class="text-secondary mb-0">{{ t('No lessons yet.', 'Bado hakuna somo.') }}</p>
        </template>
        <template v-else>
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Library', 'Maktaba') }}</h1><button v-if="can.library" class="btn btn-primary" :disabled="!page.ready" @click="open = true">{{ t('Add to library', 'Ongeza kwenye maktaba') }}</button></div>
        <input v-model="q" type="search" class="form-control" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Search the library', 'Tafuta kwenye maktaba')">
        <div v-if="tabs.length > 2" class="d-flex flex-wrap gap-2"><button v-for="[k, label] in tabs" :key="k" class="btn btn-sm" :class="kind === k ? 'btn-dark' : 'btn-outline-primary'" @click="kind = k">{{ label }}</button></div>
        <p v-if="page.data.items.some((r) => r.can_delete)" class="small text-secondary mb-0">{{ thumbSize() }}</p>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <section v-if="shelf.length"><h2 class="h4">{{ t('Teaching series', 'Mfululizo wa masomo') }}</h2><div class="films"><button v-for="s in shelf" :key="s.id" class="card series" @click="enter(s.id)"><span class="shot"><img v-if="s.cover" :src="s.cover" alt="" loading="lazy"><span class="many tag">{{ count(s) }}</span></span><span class="card-body"><span class="h5 d-block mb-1">{{ s.title }}</span><span class="small text-secondary">{{ s.kinds.map((k) => KINDS[k]()).join(' · ') }}</span></span></button></div></section>
        <h2 v-if="shelf.length && rows.length" class="h4 mb-0">{{ t('On their own', 'Vilivyo peke yake') }}</h2>
        <div v-if="videos.length" class="films"><article v-for="r in videos" :key="r.id" class="card">
            <component :is="canWatch(r) ? 'button' : 'a'" class="shot" :type="canWatch(r) ? 'button' : null" :href="canWatch(r) ? null : r.url" :target="canWatch(r) ? null : '_blank'" rel="noopener noreferrer" :aria-label="t('Play ', 'Cheza ') + r.title" @click="canWatch(r) && (watching = r)"><img v-if="poster(r)" :src="poster(r)" alt="" loading="lazy"><svg viewBox="0 0 68 68" aria-hidden="true"><circle cx="34" cy="34" r="33" fill="#142E36" fill-opacity=".85" /><path d="M27 20l23 14-23 14z" fill="#E9B44C" /></svg></component>
            <div class="card-body"><h2 class="h5 mb-1">{{ r.title }}</h2><div class="small text-secondary">{{ [t('Uploaded ', 'Imepakiwa ') + date(r.date), r.file_size && size(r.file_size), r.youtube && 'YouTube'].filter(Boolean).join(' · ') }}</div><p v-if="r.description" class="small words mb-0 mt-1">{{ r.description }}</p><div v-if="r.can_delete" class="d-flex flex-wrap gap-2 mt-2"><label v-if="r.can_delete" class="btn btn-sm btn-outline-primary">{{ r.thumb ? t('Change thumbnail', 'Badili picha') : t('Add thumbnail', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="replace($event, r)"></label><button class="btn btn-sm btn-outline-primary" @click="changing = r">{{ t('Edit', 'Hariri') }}</button><button class="btn btn-sm btn-outline-danger" @click="remove(r)">{{ t('Remove', 'Ondoa') }}</button></div></div></article></div>

        <div v-if="others.length || (page.ready && !rows.length && !shelf.length)" class="card"><div class="card-body"><div v-for="r in others" :key="r.id" class="list-row"><div :class="{ pictured: r.thumb }"><img v-if="r.thumb" :src="r.thumb" alt="" loading="lazy"><div><b>{{ r.title }}</b> <span class="badge b-plain">{{ KINDS[r.kind]() }}</span><div class="small text-secondary">{{ [t('Uploaded ', 'Imepakiwa ') + date(r.date), r.file_name, r.file_size && size(r.file_size)].filter(Boolean).join(' · ') }}</div><p v-if="r.description" class="small words mb-0">{{ r.description }}</p><audio v-if="r.kind === 'audio' && r.file" :src="r.file" controls preload="none" class="w-100 mt-2"></audio></div></div>
            <div class="d-flex flex-wrap gap-2"><a v-if="r.file" class="btn btn-sm" :class="r.kind === 'audio' ? 'btn-outline-primary' : 'btn-primary'" :href="r.kind === 'audio' ? r.file + '?save=1' : r.file" target="_blank" rel="noopener">{{ r.kind === 'audio' ? t('Download', 'Pakua') : t('Open', 'Fungua') }}</a><button v-else-if="r.drive" class="btn btn-sm btn-primary" @click="watching = r">{{ t('Open', 'Fungua') }}</button><a v-else class="btn btn-sm btn-primary" :href="r.url" target="_blank" rel="noopener noreferrer">{{ t('Open', 'Fungua') }}</a><label v-if="r.can_delete" class="btn btn-sm btn-outline-primary">{{ r.thumb ? t('Change thumbnail', 'Badili picha') : t('Add thumbnail', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="replace($event, r)"></label><button v-if="r.can_delete" class="btn btn-sm btn-outline-primary" @click="changing = r">{{ t('Edit', 'Hariri') }}</button><button v-if="r.can_delete" class="btn btn-sm btn-outline-danger" @click="remove(r)">{{ t('Remove', 'Ondoa') }}</button></div></div>
            <p v-if="page.ready && !rows.length && !shelf.length" class="text-secondary mb-0">{{ page.data.items.length ? t('Nothing matches.', 'Hakuna kinacholingana.') : t('Nothing here yet. Leaders can add videos, audio, documents and links.', 'Bado hakuna kitu. Viongozi wanaweza kuongeza video, sauti, hati na viungo.') }}</p></div></div>

        </template>
        <MediaPlayer v-if="watching" :item="watching" @close="watching = null" />

        <MediaEdit v-if="changing" :item="changing" :series="page.data.series" :items="page.data.items" @close="changing = null" @saved="changing = null; page.reload()" />
        <AppModal v-if="editing" :title="t('Edit the series', 'Hariri mfululizo')" @close="editing = null"><form class="d-grid gap-3" @submit.prevent="saveAbout"><FormField name="title" :form="about" :label="t('Name of the series', 'Jina la mfululizo')" maxlength="120" required /><FormField name="description" type="textarea" :form="about" :label="t('What it teaches', 'Unafundisha nini')" maxlength="600" />
            <div><label class="form-label" for="cover">{{ t('Picture of the series', 'Picha ya mfululizo') }}</label><img v-if="about.data.thumb || editing.picture" :src="about.data.thumb ?? editing.picture" class="cover mb-2" alt=""><input id="cover" type="file" accept="image/*" class="form-control" @change="chooseCover"><div class="form-text">{{ thumbSize() }}</div><div v-if="about.errors.thumb" class="text-danger small">{{ about.errors.thumb }}</div></div>
            <p v-if="about.problem" class="text-danger mb-0">{{ about.problem }}</p><button class="btn btn-primary" :disabled="about.sending">{{ t('Save', 'Hifadhi') }}</button><button type="button" class="btn btn-outline-danger" @click="dropSeries(editing)">{{ t('Remove the series', 'Ondoa mfululizo') }}</button></form></AppModal>
        <MaterialForm v-if="open" :uploads="page.data.uploads" :series="page.data.series" :items="page.data.items" :in-series="current?.id" @close="open = false" @saved="open = false; page.reload()" />
    </div>
</template>

<style scoped>
.films { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 270px), 1fr)); gap: 1rem; } .films .card { overflow: hidden; }
.shot { position: relative; display: block; width: 100%; aspect-ratio: 16 / 9; padding: 0; border: 0; background: var(--k-teal); overflow: hidden; } .shot img { width: 100%; height: 100%; object-fit: cover; } .shot svg { position: absolute; inset: 0; margin: auto; width: 62px; height: 62px; }
.series { padding: 0; text-align: left; color: inherit; } .many { color: var(--k-act); } .tag { position: absolute; right: .7rem; bottom: .7rem; background: var(--k-gold); color: var(--k-deep); font-weight: 900; border-radius: .4rem; padding: .15rem .65rem; } .series { box-shadow: 5px -5px 0 -1px #fffdf7, 5px -5px 0 0 var(--bs-border-color); }
.top { display: grid; gap: 1rem; } .top img, .cover { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .5rem; } .cover { max-width: 240px; display: block; } @media (min-width: 768px) { .top { grid-template-columns: 320px 1fr; align-items: center; } }
.part .card-body { display: flex; gap: 1rem; } .part .no { font-size: 2.4rem; font-weight: 900; line-height: 1; color: var(--k-act); min-width: 1.2em; } .grow { flex: 1; min-width: 0; } .grow :deep(.item:first-child) { border-top: 0; }
.pictured { display: flex; gap: .85rem; align-items: flex-start; } .pictured > div { flex: 1; min-width: 0; } .pictured > img { width: 112px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .5rem; flex: none; }
</style>

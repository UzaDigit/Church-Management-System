<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { act, api, ask, can, say, useForm, usePage } from '../store';
import { KINDS } from '../labels';
import { date, t } from '../i18n';
const page = usePage('library', { items: [], uploads: null });
const open = ref(false); const q = ref(''); const kind = ref(''); const watching = ref(null);
const how = ref('file'); const file = ref(null); const sent = ref(0); const busy = ref(false); const thumb = ref(null);
const form = useForm({ title: '', url: '', kind: 'video', description: '' });
let sending = null;
const rows = computed(() => page.data.items.filter((r) => (!kind.value || r.kind === kind.value) && [r.title, r.description, r.file_name].join(' ').toLowerCase().includes(q.value.toLowerCase())));
const videos = computed(() => rows.value.filter((r) => r.kind === 'video')); const others = computed(() => rows.value.filter((r) => r.kind !== 'video'));
const tabs = computed(() => [['', t('All', 'Zote')], ...Object.entries(KINDS).filter(([k]) => page.data.items.some((r) => r.kind === k)).map(([k, l]) => [k, l()])]);
const accept = computed(() => Object.values(page.data.uploads ?? {}).flatMap((u) => u.types.map((x) => '.' + x)).join(','));
const size = (n) => (n >= 1048576 ? `${(n / 1048576).toFixed(n > 10485760 ? 0 : 1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);
const poster = (r) => r.thumb ?? (r.youtube ? `https://i.ytimg.com/vi/${r.youtube}/hqdefault.jpg` : null);
const canWatch = (r) => r.youtube || r.drive || r.file;
const start = () => { form.reset({ title: '', url: '', kind: 'video', description: '' }); file.value = null; thumb.value = null; sent.value = 0; how.value = page.data.uploads ? 'file' : 'link'; open.value = true; };
const choose = (e) => { file.value = e.target.files[0] ?? null; form.errors = {}; form.problem = ''; if (file.value && !form.data.title) form.data.title = file.value.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').slice(0, 160); };

/** Makes a chosen picture small enough to keep with the item. */
async function shrink(f) {
    const address = URL.createObjectURL(f);
    try {
        const image = new Image(); image.src = address; await image.decode();
        const k = Math.min(1, 640 / Math.max(image.naturalWidth, image.naturalHeight));
        const c = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(image.naturalWidth * k)), height: Math.max(1, Math.round(image.naturalHeight * k)) });
        const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(image, 0, 0, c.width, c.height);
        return c.toDataURL('image/jpeg', 0.8);
    } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); return null; } finally { URL.revokeObjectURL(address); }
}
const chooseThumb = async (e) => { const f = e.target.files[0]; e.target.value = ''; if (f) thumb.value = (await shrink(f)) ?? thumb.value; };
const replace = async (e, r) => { const f = e.target.files[0]; e.target.value = ''; const x = f && await shrink(f); if (x) { await act('PUT', `library/${r.id}/thumb`, { thumb: x }); page.reload(); } };

/** One small picture from an uploaded video. Some phones cannot do it; then the card simply has no picture. */
const picture = (f) => new Promise((resolve) => {
    if (!f.type.startsWith('video/')) return resolve(null);
    const v = Object.assign(document.createElement('video'), { muted: true, playsInline: true, preload: 'auto', src: URL.createObjectURL(f) });
    const end = (x) => { clearTimeout(limit); URL.revokeObjectURL(v.src); resolve(x); };
    const limit = setTimeout(() => end(null), 8000);
    v.onloadeddata = () => { v.currentTime = Math.min(2, (v.duration || 2) / 3); };
    v.onseeked = () => { try { const w = 480; const c = Object.assign(document.createElement('canvas'), { width: w, height: Math.round((w * v.videoHeight) / v.videoWidth) }); c.getContext('2d').drawImage(v, 0, 0, c.width, c.height); end(c.toDataURL('image/jpeg', 0.7)); } catch { end(null); } };
    v.onerror = () => end(null);
});
const put = (to, f) => new Promise((resolve, reject) => {
    const x = sending = new XMLHttpRequest();
    x.open('PUT', to.url); x.setRequestHeader('Content-Type', to.type);
    x.upload.onprogress = (e) => { sent.value = Math.round((e.loaded / e.total) * 100); };
    x.onload = () => (x.status < 300 ? resolve() : reject(new Error()));
    x.onerror = x.onabort = () => reject(new Error());
    x.send(f);
});
async function save() {
    if (how.value === 'link') { form.data.thumb = thumb.value; if (await form.send('POST', 'library')) { open.value = false; page.reload(); } return; }
    if (!file.value) { form.problem = t('Choose a file first.', 'Chagua faili kwanza.'); return; }
    busy.value = true; form.errors = {}; form.problem = ''; sent.value = 0;
    try {
        const to = await api('POST', 'library/upload', { name: file.value.name, size: file.value.size });
        const small = thumb.value ?? await picture(file.value);
        await put(to, file.value).catch(() => { throw new Error(t('The upload stopped. Check your internet and try again.', 'Upakiaji umekatika. Kagua intaneti kisha jaribu tena.')); });
        await api('POST', 'library', { title: form.data.title, description: form.data.description, kind: to.kind, ticket: to.ticket, thumb: small });
        open.value = false; page.reload();
    } catch (e) { form.problem = Object.values(e.errors ?? {})[0]?.[0] ?? e.message; } finally { busy.value = false; sending = null; }
}
const shut = async () => { if (sending) sending.abort(); open.value = false; };
const remove = async (r) => { if (await ask(t('Remove this from the library? An uploaded file is deleted.', 'Uondoe hii kwenye maktaba? Faili lililopakiwa litafutwa.'))) { await act('DELETE', `library/${r.id}`); page.reload(); } };
const warn = (e) => { if (busy.value) e.preventDefault(); };
addEventListener('beforeunload', warn); onBeforeUnmount(() => { removeEventListener('beforeunload', warn); sending?.abort(); });
</script>

<template>
    <div class="d-grid gap-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Library', 'Maktaba') }}</h1><button v-if="can.library" class="btn btn-primary" :disabled="!page.ready" @click="start">{{ t('Add to library', 'Ongeza kwenye maktaba') }}</button></div>
        <input v-model="q" type="search" class="form-control" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Search the library', 'Tafuta kwenye maktaba')">
        <div v-if="tabs.length > 2" class="d-flex flex-wrap gap-2"><button v-for="[k, label] in tabs" :key="k" class="btn btn-sm" :class="kind === k ? 'btn-dark' : 'btn-outline-primary'" @click="kind = k">{{ label }}</button></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <div v-if="videos.length" class="films"><article v-for="r in videos" :key="r.id" class="card">
            <component :is="canWatch(r) ? 'button' : 'a'" class="shot" :type="canWatch(r) ? 'button' : null" :href="canWatch(r) ? null : r.url" :target="canWatch(r) ? null : '_blank'" rel="noopener noreferrer" :aria-label="t('Play ', 'Cheza ') + r.title" @click="canWatch(r) && (watching = r)"><img v-if="poster(r)" :src="poster(r)" alt="" loading="lazy"><svg viewBox="0 0 68 68" aria-hidden="true"><circle cx="34" cy="34" r="33" fill="#142E36" fill-opacity=".85" /><path d="M27 20l23 14-23 14z" fill="#E9B44C" /></svg></component>
            <div class="card-body"><h2 class="h5 mb-1">{{ r.title }}</h2><div class="small text-secondary">{{ [t('Uploaded ', 'Imepakiwa ') + date(r.date), r.file_size && size(r.file_size), r.youtube && 'YouTube'].filter(Boolean).join(' · ') }}</div><p v-if="r.description" class="small words mb-0 mt-1">{{ r.description }}</p><div v-if="r.can_delete" class="d-flex flex-wrap gap-2 mt-2"><label v-if="r.can_delete" class="btn btn-sm btn-outline-primary">{{ r.thumb ? t('Change thumbnail', 'Badili picha') : t('Add thumbnail', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="replace($event, r)"></label><button class="btn btn-sm btn-outline-danger" @click="remove(r)">{{ t('Remove', 'Ondoa') }}</button></div></div></article></div>

        <div v-if="others.length || (page.ready && !rows.length)" class="card"><div class="card-body"><div v-for="r in others" :key="r.id" class="list-row"><div :class="{ pictured: r.thumb }"><img v-if="r.thumb" :src="r.thumb" alt="" loading="lazy"><div><b>{{ r.title }}</b> <span class="badge b-plain">{{ KINDS[r.kind]() }}</span><div class="small text-secondary">{{ [t('Uploaded ', 'Imepakiwa ') + date(r.date), r.file_name, r.file_size && size(r.file_size)].filter(Boolean).join(' · ') }}</div><p v-if="r.description" class="small words mb-0">{{ r.description }}</p><audio v-if="r.kind === 'audio' && r.file" :src="r.file" controls preload="none" class="w-100 mt-2"></audio></div></div>
            <div class="d-flex flex-wrap gap-2"><a v-if="r.file" class="btn btn-sm" :class="r.kind === 'audio' ? 'btn-outline-primary' : 'btn-primary'" :href="r.kind === 'audio' ? r.file + '?save=1' : r.file" target="_blank" rel="noopener">{{ r.kind === 'audio' ? t('Download', 'Pakua') : t('Open', 'Fungua') }}</a><button v-else-if="r.drive" class="btn btn-sm btn-primary" @click="watching = r">{{ t('Open', 'Fungua') }}</button><a v-else class="btn btn-sm btn-primary" :href="r.url" target="_blank" rel="noopener noreferrer">{{ t('Open', 'Fungua') }}</a><label v-if="r.can_delete" class="btn btn-sm btn-outline-primary">{{ r.thumb ? t('Change thumbnail', 'Badili picha') : t('Add thumbnail', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="replace($event, r)"></label><button v-if="r.can_delete" class="btn btn-sm btn-outline-danger" @click="remove(r)">{{ t('Remove', 'Ondoa') }}</button></div></div>
            <p v-if="page.ready && !rows.length" class="text-secondary mb-0">{{ page.data.items.length ? t('Nothing matches.', 'Hakuna kinacholingana.') : t('Nothing here yet. Leaders can add videos, audio, documents and links.', 'Bado hakuna kitu. Viongozi wanaweza kuongeza video, sauti, hati na viungo.') }}</p></div></div>

        <AppModal v-if="watching" :title="watching.title" @close="watching = null"><div class="screen"><iframe v-if="watching.youtube" :src="`https://www.youtube-nocookie.com/embed/${watching.youtube}?autoplay=1&rel=0`" :title="watching.title" referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe><iframe v-else-if="watching.drive" :src="`https://drive.google.com/file/d/${watching.drive}/preview`" :title="watching.title" allow="autoplay; fullscreen" allowfullscreen></iframe><video v-else :src="watching.file" controls autoplay playsinline></video></div><p v-if="watching.description" class="words mt-3 mb-0">{{ watching.description }}</p><a v-if="watching.url" class="btn btn-sm btn-outline-primary mt-3" :href="watching.url" target="_blank" rel="noopener noreferrer">{{ watching.youtube ? t('Open in YouTube', 'Fungua YouTube') : t('Open in Google Drive', 'Fungua Google Drive') }}</a></AppModal>

        <AppModal v-if="open" :title="t('Add to library', 'Ongeza kwenye maktaba')" @close="shut"><form class="d-grid gap-3" @submit.prevent="save">
            <div v-if="page.data.uploads" class="d-flex gap-2"><button type="button" class="btn flex-fill" :class="how === 'file' ? 'btn-dark' : 'btn-outline-primary'" :disabled="busy" @click="how = 'file'">{{ t('Upload a file', 'Pakia faili') }}</button><button type="button" class="btn flex-fill" :class="how === 'link' ? 'btn-dark' : 'btn-outline-primary'" :disabled="busy" @click="how = 'link'">{{ t('YouTube or link', 'YouTube au kiungo') }}</button></div>
            <div v-if="how === 'file'"><label class="form-label" for="lib-file">{{ t('Video, audio or document', 'Video, sauti au hati') }}</label><input id="lib-file" type="file" class="form-control" :accept="accept" :disabled="busy" @change="choose"><div class="form-text">{{ t(`Video up to ${page.data.uploads.video.max} MB, audio ${page.data.uploads.audio.max} MB, documents ${page.data.uploads.document.max} MB. Put long videos on YouTube and add the link.`, `Video hadi MB ${page.data.uploads.video.max}, sauti MB ${page.data.uploads.audio.max}, hati MB ${page.data.uploads.document.max}. Video ndefu ziweke YouTube kisha uongeze kiungo.`) }}</div></div>
            <template v-else><FormField name="url" type="url" :form="form" :label="t('Link', 'Kiungo')" placeholder="https://youtube.com/…" required /><FormField name="kind" :form="form" :label="t('Type', 'Aina')" :options="Object.entries(KINDS).map(([value, l]) => ({ value, label: l() }))" /></template>
            <FormField name="title" :form="form" :label="t('Title', 'Kichwa')" maxlength="160" required />
            <div><label class="form-label" for="lib-thumb">{{ t('Thumbnail picture (optional)', 'Picha ya utambulisho (si lazima)') }}</label><div class="d-flex align-items-center gap-3"><img v-if="thumb" :src="thumb" class="chosen" :alt="t('Chosen thumbnail', 'Picha uliyochagua')"><input id="lib-thumb" type="file" accept="image/*" class="form-control" :disabled="busy" @change="chooseThumb"></div><button v-if="thumb" type="button" class="btn btn-sm btn-outline-danger mt-2" :disabled="busy" @click="thumb = null">{{ t('Remove picture', 'Ondoa picha') }}</button><div v-else class="form-text">{{ t('Without one, a video uses its own picture.', 'Usipoweka, video itatumia picha yake yenyewe.') }}</div></div>
            <FormField name="description" type="textarea" :form="form" :label="t('Description', 'Maelezo')" maxlength="600" />
            <div v-if="busy"><div class="progress"><div class="progress-bar" :style="{ width: sent + '%' }"></div></div><p class="small mb-0 mt-1">{{ sent < 100 ? t('Uploading', 'Inapakia') + ` ${sent}%. ` + t('Keep this page open.', 'Usifunge ukurasa huu.') : t('Finishing…', 'Inamalizia…') }}</p></div>
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="busy || form.sending">{{ how === 'file' ? t('Upload', 'Pakia') : t('Save', 'Hifadhi') }}</button>
        </form></AppModal>
    </div>
</template>

<style scoped>
.films { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 270px), 1fr)); gap: 1rem; } .films .card { overflow: hidden; }
.shot { position: relative; display: block; width: 100%; aspect-ratio: 16 / 9; padding: 0; border: 0; background: var(--k-teal); overflow: hidden; } .shot img { width: 100%; height: 100%; object-fit: cover; } .shot svg { position: absolute; inset: 0; margin: auto; width: 62px; height: 62px; }
.screen { aspect-ratio: 16 / 9; background: #000; border-radius: .5rem; overflow: hidden; } .screen iframe, .screen video { width: 100%; height: 100%; border: 0; display: block; }
.pictured { display: flex; gap: .85rem; align-items: flex-start; } .pictured > div { flex: 1; min-width: 0; } .pictured > img { width: 88px; aspect-ratio: 1; object-fit: cover; border-radius: .5rem; flex: none; } .chosen { width: 96px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .4rem; flex: none; }
</style>

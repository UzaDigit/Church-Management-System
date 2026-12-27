<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { api, useForm } from '../store';
import { KINDS } from '../labels';
import { t } from '../i18n';
import { isFileName } from '../media';
import { drawPoster, guess } from '../posters';
import SeriesFields from './SeriesFields.vue';
import { picture, shrink, thumbSize } from '../pictures';
/** Adds one video, audio, document or link: to the library, or to one week of a class (weekId). */
const props = defineProps({ uploads: Object, weekId: Number, series: { type: Array, default: () => [] }, items: { type: Array, default: () => [] }, inSeries: Number });
const emit = defineEmits(['close', 'saved']);
const how = ref(props.uploads ? 'file' : 'link'); const file = ref(null); const sent = ref(0); const busy = ref(false); const thumb = ref(null);
const form = useForm({ title: '', url: '', kind: 'video', description: '', class_week_id: props.weekId ?? null, series_id: props.inSeries ?? null, series_title: null, part: null });
let sending = null;
const accept = computed(() => Object.values(props.uploads ?? {}).flatMap((u) => u.types.map((x) => '.' + x)).join(','));
const choose = (e) => { file.value = e.target.files[0] ?? null; form.errors = {}; form.problem = ''; if (file.value && !form.data.title && !form.data.series_id && !form.data.series_title && !isFileName(file.value.name)) form.data.title = file.value.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').slice(0, 160); };
const chooseThumb = async (e) => { const f = e.target.files[0]; e.target.value = ''; if (f) thumb.value = (await shrink(f)) ?? thumb.value; };
const put = (to, f) => new Promise((resolve, reject) => {
    const x = sending = new XMLHttpRequest();
    x.open('PUT', to.url); x.setRequestHeader('Content-Type', to.type);
    x.upload.onprogress = (e) => { sent.value = Math.round((e.loaded / e.total) * 100); };
    x.onload = () => (x.status < 300 ? resolve() : reject(new Error()));
    x.onerror = x.onabort = () => reject(new Error());
    x.send(f);
});
/** Without a chosen picture, a library item gets one made from its title. It can be changed afterwards. */
const made = async (kind) => {
    if (props.weekId) return null;
    const s = props.series.find((x) => x.id === form.data.series_id)?.title ?? form.data.series_title; const words = (s || form.data.title).slice(0, 60);
    try { return await drawPoster({ scene: guess(`${words} ${form.data.title}`, kind), title: words, sub: s && form.data.part ? t(`Part ${form.data.part}`, `Sehemu ya ${form.data.part}`) : '' }); } catch { return null; }
};
async function save() {
    if (how.value === 'link') { form.data.thumb = thumb.value ?? (/youtu\.?be/.test(form.data.url) ? null : await made(form.data.kind)); if (await form.send('POST', 'library')) emit('saved'); return; }
    if (!file.value) { form.problem = t('Choose a file first.', 'Chagua faili kwanza.'); return; }
    busy.value = true; form.errors = {}; form.problem = ''; sent.value = 0;
    try {
        const to = await api('POST', 'library/upload', { name: file.value.name, size: file.value.size });
        const small = thumb.value ?? await picture(file.value) ?? await made(to.kind);
        await put(to, file.value).catch(() => { throw new Error(t('The upload stopped. Check your internet and try again.', 'Upakiaji umekatika. Kagua intaneti kisha jaribu tena.')); });
        await api('POST', 'library', { title: form.data.title, description: form.data.description, class_week_id: props.weekId ?? null, series_id: form.data.series_id, series_title: form.data.series_title, part: form.data.part, kind: to.kind, ticket: to.ticket, thumb: small });
        busy.value = false; emit('saved');
    } catch (e) { form.problem = Object.values(e.errors ?? {})[0]?.[0] ?? e.message; } finally { busy.value = false; sending = null; }
}
const shut = () => { if (sending) sending.abort(); emit('close'); };
const warn = (e) => { if (busy.value) e.preventDefault(); };
addEventListener('beforeunload', warn); onBeforeUnmount(() => { removeEventListener('beforeunload', warn); sending?.abort(); });
</script>

<template>
    <AppModal :title="weekId ? t('Add to this week', 'Ongeza kwenye wiki hii') : t('Add to library', 'Ongeza kwenye maktaba')" @close="shut"><form class="d-grid gap-3" @submit.prevent="save">
        <div v-if="uploads" class="d-flex gap-2"><button type="button" class="btn flex-fill" :class="how === 'file' ? 'btn-dark' : 'btn-outline-primary'" :disabled="busy" @click="how = 'file'">{{ t('Upload a file', 'Pakia faili') }}</button><button type="button" class="btn flex-fill" :class="how === 'link' ? 'btn-dark' : 'btn-outline-primary'" :disabled="busy" @click="how = 'link'">{{ t('YouTube or link', 'YouTube au kiungo') }}</button></div>
        <div v-if="how === 'file'"><label class="form-label" for="lib-file">{{ t('Video, audio or document', 'Video, sauti au hati') }}</label><input id="lib-file" type="file" class="form-control" :accept="accept" :disabled="busy" @change="choose"><div class="form-text">{{ t(`Video up to ${uploads.video.max} MB, audio ${uploads.audio.max} MB, documents ${uploads.document.max} MB. Put long videos on YouTube and add the link.`, `Video hadi MB ${uploads.video.max}, sauti MB ${uploads.audio.max}, hati MB ${uploads.document.max}. Video ndefu ziweke YouTube kisha uongeze kiungo.`) }}</div></div>
        <template v-else><FormField name="url" type="url" :form="form" :label="t('Link', 'Kiungo')" placeholder="https://youtube.com/…" required /><FormField name="kind" :form="form" :label="t('Type', 'Aina')" :options="Object.entries(KINDS).map(([value, l]) => ({ value, label: l() }))" /></template>
        <SeriesFields v-if="!weekId" :form="form" :series="series" :items="items" />
        <FormField name="title" :form="form" :label="t('Title', 'Kichwa')" maxlength="160" required />
        <div><label class="form-label" for="lib-thumb">{{ t('Thumbnail picture (optional)', 'Picha ya utambulisho (si lazima)') }}</label><div class="d-flex align-items-center gap-3"><img v-if="thumb" :src="thumb" class="chosen" :alt="t('Chosen thumbnail', 'Picha uliyochagua')"><input id="lib-thumb" type="file" accept="image/*" class="form-control" :disabled="busy" @change="chooseThumb"></div><button v-if="thumb" type="button" class="btn btn-sm btn-outline-danger mt-2" :disabled="busy" @click="thumb = null">{{ t('Remove picture', 'Ondoa picha') }}</button><div class="form-text">{{ thumbSize() }}</div><div v-if="!thumb" class="form-text">{{ t('Without one, a video uses its own picture, and anything else gets one made from its title.', 'Usipoweka, video itatumia picha yake, na vingine vitatengenezewa picha kutokana na kichwa.') }}</div></div>
        <FormField name="description" type="textarea" :form="form" :label="t('Description', 'Maelezo')" maxlength="600" />
        <div v-if="busy"><div class="progress"><div class="progress-bar" :style="{ width: sent + '%' }"></div></div><p class="small mb-0 mt-1">{{ sent < 100 ? t('Uploading', 'Inapakia') + ` ${sent}%. ` + t('Keep this page open.', 'Usifunge ukurasa huu.') : t('Finishing…', 'Inamalizia…') }}</p></div>
        <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="busy || form.sending">{{ how === 'file' ? t('Upload', 'Pakia') : t('Save', 'Hifadhi') }}</button>
    </form></AppModal>
</template>

<style scoped>.chosen { width: 96px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .4rem; flex: none; }</style>

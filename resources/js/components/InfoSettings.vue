<script setup>
import { ref, watch } from 'vue';
import { act, ask, say, useForm, usePage } from '../store';
import { crop } from '../picture';
import { t } from '../i18n';
import Icon from './Icon.vue';
import { CHOICES } from '../icons';
/** Everything on the About KDTC page: words, lists and the founder's photo. */
const page = usePage('public/info', {}); const form = useForm({}); const open = ref(false); const lang = ref('sw'); const busy = ref(false);
const fresh = () => form.reset(JSON.parse(JSON.stringify(page.data.info)));
watch(() => page.ready, (r) => r && fresh(), { immediate: true });
const BLOCKS = () => [['story', t('Our story', 'Hadithi yetu'), 12, 6000], ['mission', t('Our mission', 'Utume wetu'), 3, 600], ['verse', t('Verse', 'Mstari wa Biblia'), 2, 400], ['belief', t('How we do it: introduction', 'Jinsi tunavyofanya: utangulizi'), 3, 600], ['when', t('Areas of training: introduction', 'Maeneo ya mafunzo: utangulizi'), 3, 600]];
const LISTS = () => [['approach', t('How we do it', 'Jinsi tunavyofanya')], ['work', t('What we do', 'Tunachofanya')], ['training', t('Areas of training', 'Maeneo ya mafunzo')]];
const add = (k) => form.data[k].push({ icon: 'book', name: { sw: '', en: '' }, text: { sw: '', en: '' } });
const move = (k, i) => { const l = form.data[k]; l.splice(i - 1, 0, l.splice(i, 1)[0]); };
// Both languages are needed, and only one is on the screen: open the one with the empty field.
const save = async () => {
    const empty = (g) => [...BLOCKS().map(([k]) => form.data[k][g]), form.data.founder.title[g], ...LISTS().flatMap(([k]) => form.data[k].flatMap((i) => [i.name[g], i.text[g]]))].some((v) => !v?.trim());
    const other = lang.value === 'sw' ? 'en' : 'sw';
    if (empty(other)) { lang.value = other; return say(other === 'en' ? t('Fill in the English too.', 'Jaza na Kiingereza pia.') : t('Fill in the Swahili too.', 'Jaza na Kiswahili pia.')); }
    if (await form.send('PUT', 'settings/info')) { await page.reload(); fresh(); }
};
const restore = async () => { if (await ask(t('Bring back the words that came with the system?', 'Urudishe maneno yaliyokuja na mfumo?'))) { await act('PUT', 'settings/info', { restore: true }); await page.reload(); fresh(); } };
const photo = async (e) => { const file = e.target.files[0]; e.target.value = ''; if (!file) return; busy.value = true; try { const x = await crop(file, 720, 900); if (x) { await act('POST', 'settings/founder-photo', { image: x }); await page.reload(); } } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); } finally { busy.value = false; } };
const noPhoto = async () => { await act('POST', 'settings/founder-photo', { image: null }); await page.reload(); };
</script>

<template>
    <div class="card"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="card-title mb-1">{{ t('About KDTC page', 'Ukurasa wa Kuhusu KDTC') }}</h2><div class="small text-secondary">{{ t('Our story, mission, founder, what we do and areas of training', 'Hadithi yetu, utume, mwanzilishi, tunachofanya na maeneo ya mafunzo') }}</div></div><div class="d-flex gap-2 align-self-start"><a class="btn btn-sm btn-outline-primary" href="/about" target="_blank">{{ t('Open the page', 'Fungua ukurasa') }}</a><button class="btn btn-sm btn-primary" @click="open = !open">{{ open ? t('Hide', 'Ficha') : t('Change', 'Badili') }}</button></div></div>
        <div v-if="open && page.ready" class="d-grid gap-3 mt-3"><div class="line d-flex align-items-center gap-3"><img v-if="page.data.photo" :src="page.data.photo" alt="" width="72" height="90" class="rounded"><div><b class="d-block mb-2">{{ t('Photo of the founder', 'Picha ya mwanzilishi') }}</b><div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary" :class="{ disabled: busy }">{{ page.data.photo ? t('Change photo', 'Badili picha') : t('Add photo', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="photo"></label><button v-if="page.data.photo_own" type="button" class="btn btn-sm btn-outline-danger" @click="noPhoto">{{ t('Remove', 'Ondoa') }}</button></div></div></div>
        <form class="d-grid gap-3" @submit.prevent="save"><div class="d-flex gap-2"><button v-for="[k, l] in [['sw', 'Kiswahili'], ['en', 'English']]" :key="k" type="button" class="btn btn-sm" :class="lang === k ? 'btn-dark' : 'btn-outline-primary'" @click="lang = k">{{ l }}</button></div>
            <div v-for="[k, l, rows, max] in BLOCKS()" :key="k"><label class="form-label" :for="`in-${k}`">{{ l }}</label><textarea :id="`in-${k}`" v-model="form.data[k][lang]" class="form-control" :rows="rows" :maxlength="max" required></textarea></div>
            <div class="row g-3"><div class="col-sm-6"><label class="form-label" for="in-fn">{{ t('Name of the founder', 'Jina la mwanzilishi') }}</label><input id="in-fn" v-model="form.data.founder.name" class="form-control" maxlength="120" required></div><div class="col-sm-6"><label class="form-label" for="in-ft">{{ t('Title', 'Cheo') }}</label><input id="in-ft" v-model="form.data.founder.title[lang]" class="form-control" maxlength="120" required></div></div>
            <div v-for="[k, l] in LISTS()" :key="k"><h3 class="h5">{{ l }}</h3><div v-for="(i, n) in form.data[k]" :key="n" class="line mb-2 d-grid gap-2"><div class="d-flex align-items-center gap-2"><Icon :name="i.icon" :size="26" /><select v-model="i.icon" class="form-select" :aria-label="t('Icon', 'Alama')"><option v-for="(x, c) in CHOICES" :key="c" :value="c">{{ x() }}</option></select></div><input v-model="i.name[lang]" class="form-control fw-bold" maxlength="120" required :aria-label="t('Name', 'Jina')" :placeholder="t('Name', 'Jina')"><textarea v-model="i.text[lang]" class="form-control" rows="2" maxlength="600" required :aria-label="t('Words', 'Maelezo')" :placeholder="t('Words', 'Maelezo')"></textarea><div class="d-flex gap-2"><button v-if="n" type="button" class="btn btn-sm btn-outline-primary" @click="move(k, n)">{{ t('Move up', 'Pandisha') }}</button><button type="button" class="btn btn-sm btn-outline-danger" @click="form.data[k].splice(n, 1)">{{ t('Remove', 'Ondoa') }}</button></div></div><button v-if="form.data[k].length < 20" type="button" class="btn btn-sm btn-outline-primary" @click="add(k)">{{ t('Add', 'Ongeza') }}</button></div>
            <p v-if="form.problem || Object.keys(form.errors).length" class="text-danger mb-0">{{ form.problem || Object.values(form.errors)[0] }}</p><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button><button v-if="page.data.own" type="button" class="btn btn-outline-danger" @click="restore">{{ t('Bring back the first words', 'Rudisha maneno ya mwanzo') }}</button></div></form></div></div></div>
</template>

<style scoped>.line { border: 1px solid var(--bs-border-color); border-radius: .5rem; padding: .8rem; }</style>

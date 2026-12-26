<script setup>
import { computed, ref } from 'vue';
import { act, ask, can, useForm, usePage } from '../store';
import { KINDS, options } from '../labels';
import { t } from '../i18n';
const page = usePage('library', []);
const open = ref(false); const q = ref('');
const form = useForm({ title: '', url: '', kind: 'video', week: null, description: '' });
const rows = computed(() => page.data.filter((r) => (r.title + ' ' + (r.description ?? '')).toLowerCase().includes(q.value.toLowerCase())));
const send = async () => { if (await form.send('POST', 'library')) { open.value = false; page.reload(); } };
const remove = async (r) => { if (await ask(t('Remove this from the library?', 'Uondoe hii kwenye maktaba?'))) { await act('DELETE', `library/${r.id}`); page.reload(); } };
</script>

<template>
    <div class="d-grid gap-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Library', 'Maktaba') }}</h1><button v-if="can.library" class="btn btn-primary" @click="form.reset(); open = true">{{ t('Add material', 'Ongeza somo') }}</button></div>
        <input v-model="q" type="search" class="form-control" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Search the library', 'Tafuta kwenye maktaba')">
        <div class="card"><div class="card-body"><div v-for="r in rows" :key="r.id" class="list-row"><div><b>{{ r.title }}</b> <span class="badge b-plain">{{ KINDS[r.kind]() }}</span> <span v-if="r.week" class="badge b-plain">{{ t('Week', 'Wiki') }} {{ r.week }}</span><p class="small words text-secondary mb-0">{{ r.description }}</p></div><div class="d-flex gap-2"><a class="btn btn-sm btn-primary" :href="r.url" target="_blank" rel="noopener noreferrer">{{ t('Open', 'Fungua') }}</a><button v-if="can.library" class="btn btn-sm btn-outline-danger" @click="remove(r)">{{ t('Remove', 'Ondoa') }}</button></div></div><p v-if="page.ready && !rows.length" class="text-secondary mb-0">{{ t('Nothing here yet. Leaders can add links to videos, audio, books and notes.', 'Bado hakuna kitu. Viongozi wanaweza kuongeza viungo vya video, sauti, vitabu na vitini.') }}</p></div></div>
        <AppModal v-if="open" :title="t('Add material', 'Ongeza somo')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="title" :form="form" :label="t('Title', 'Kichwa')" required /><FormField name="url" type="url" :form="form" :label="t('Link (YouTube, Google Drive or website)', 'Kiungo (YouTube, Google Drive au tovuti)')" placeholder="https://" required /><div class="row g-3"><div class="col-6"><FormField name="kind" :form="form" :label="t('Type', 'Aina')" :options="options(KINDS)" /></div><div class="col-6"><FormField name="week" :form="form" :label="t('Lesson week', 'Wiki ya somo')" :empty="t('Any', 'Yoyote')" :options="Array.from({ length: 10 }, (_, i) => ({ value: i + 1, label: String(i + 1) }))" /></div></div><FormField name="description" type="textarea" :form="form" :label="t('Description', 'Maelezo')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>
</template>

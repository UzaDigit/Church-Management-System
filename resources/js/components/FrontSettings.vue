<script setup>
import { ref } from 'vue';
import { api, ask, say, store, useForm } from '../store';
import { t } from '../i18n';
/** The words at the top of the public page, and the services below them. */
const copy = () => JSON.parse(JSON.stringify(store.state.public.front));
const form = useForm(copy()); const open = ref(false);
const save = () => form.send('PUT', 'settings/front');
const restore = async () => { if (await ask(t('Bring back the words that came with the system?', 'Urudishe maneno yaliyokuja na mfumo?'))) { try { await api('PUT', 'settings/front', { restore: true }); form.reset(copy()); } catch (e) { say(e.message); } } };
</script>

<template>
    <div class="card"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-2"><div><h2 class="card-title mb-1">{{ t('Words of the public page', 'Maneno ya ukurasa wa umma') }}</h2><div class="small text-secondary">{{ t('The title, the introduction, "Who we are" and "What we offer"', 'Kichwa, utangulizi, "Sisi ni nani" na "Huduma zetu"') }}</div></div><button class="btn btn-sm btn-primary align-self-start" @click="open = !open">{{ open ? t('Hide', 'Ficha') : t('Change', 'Badili') }}</button></div>
        <form v-if="open" class="d-grid gap-3 mt-3" @submit.prevent="save"><div v-for="[k, l, max] in [['title', t('Title', 'Kichwa'), 120], ['intro', t('Introduction', 'Utangulizi'), 900], ['about', t('Who we are', 'Sisi ni nani'), 1500], ['gains', t('What a church gains, one on each line', 'Kanisa linanufaikaje, kila jambo mstari wake'), 1500], ['gains_org', t('What a faith-based organisation gains, one on each line', 'Taasisi ya kidini inanufaikaje, kila jambo mstari wake'), 1500]]" :key="k" class="row g-2"><div v-for="[g, n] in [['sw', 'Kiswahili'], ['en', 'English']]" :key="g" class="col-md-6"><label class="form-label" :for="`fr-${k}-${g}`">{{ l }}, {{ n }}</label><textarea v-if="k !== 'title'" :id="`fr-${k}-${g}`" v-model="form.data[k][g]" class="form-control" rows="6" :maxlength="max" required></textarea><input v-else :id="`fr-${k}-${g}`" v-model="form.data[k][g]" class="form-control" :maxlength="max" required></div></div>
            <h3 class="h5 mb-0">{{ t('What we offer', 'Huduma zetu') }}</h3><div v-for="(s, k) in form.data.services" :key="k" class="line"><div class="form-check mb-2"><input :id="`fs-${k}`" type="checkbox" class="form-check-input" :checked="!s.off" @change="s.off = !s.off"><label :for="`fs-${k}`" class="form-check-label fw-bold">{{ t(s.name.en, s.name.sw) }}</label></div><div v-if="!s.off" class="row g-2"><div v-for="g in ['sw', 'en']" :key="g" class="col-md-6 d-grid gap-2"><input v-model="s.name[g]" class="form-control" maxlength="80" required :aria-label="`${t('Name', 'Jina')} ${g}`"><input v-model="s.text[g]" class="form-control" maxlength="200" required :aria-label="`${t('Words', 'Maelezo')} ${g}`"></div></div></div>
            <p v-if="form.problem || Object.keys(form.errors).length" class="text-danger mb-0">{{ form.problem || Object.values(form.errors)[0] }}</p><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button><button type="button" class="btn btn-outline-danger" @click="restore">{{ t('Bring back the first words', 'Rudisha maneno ya mwanzo') }}</button></div></form></div></div>
</template>

<style scoped>.line { border: 1px solid var(--bs-border-color); border-radius: .5rem; padding: .8rem; }</style>

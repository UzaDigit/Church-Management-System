<script setup>
import { reactive, ref, watch } from 'vue';
import ActionList from './ActionList.vue';
import { api, usePage } from '../store';
import { make, useDates } from '../dates';
import { locale, t } from '../i18n';
/** The latest actions, and the whole history in a window: by kind, by words, forty at a time. */
const page = usePage('audit', { rows: [], more: false });
// The server writes these words, so another language is a new question.
watch(() => locale.lang, page.reload);
const open = ref(false); const all = reactive({ rows: [], more: false, kind: '', q: '', busy: false, problem: '' });
const KINDS = () => [['', t('All', 'Zote')], ['people', t('People', 'Watu')], ['money', t('Money', 'Fedha')], ['teaching', t('Teaching', 'Mafundisho')], ['site', t('Website', 'Tovuti')], ['reports', t('Reports', 'Ripoti')], ['settings', t('Settings', 'Mipangilio')]];
const dates = useDates(); let turn = 0;
const read = async (more = false) => {
    const mine = ++turn; all.busy = true; all.problem = '';
    try {
        const got = await api('GET', `audit?${new URLSearchParams({ kind: all.kind, q: all.q, from: dates.value.from, to: dates.value.to, ...(more ? { before: all.rows.at(-1).id } : {}) })}`);
        if (mine === turn) { all.rows = more ? [...all.rows, ...got.rows] : got.rows; all.more = got.more; }
    } catch (e) { if (mine === turn) all.problem = e.message; } finally { if (mine === turn) all.busy = false; }
};
const show = () => { all.kind = ''; all.q = ''; dates.value = make('all'); open.value = true; read(); };
let wait; watch(() => [all.kind, all.q, dates.value], ([k], [was]) => { if (!open.value) return; clearTimeout(wait); wait = setTimeout(read, k !== was ? 0 : 300); });
</script>

<template>
    <div class="card latest" :class="{ some: page.data.rows.length }"><div class="card-body"><div class="top"><h2 class="card-title mb-0">{{ t('Recent actions', 'Hatua za karibuni') }}</h2><button v-if="page.data.rows.length" type="button" class="btn btn-sm btn-outline-primary" @click="show">{{ t('See all', 'Ona zote') }}</button></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p><div v-else-if="page.data.rows.length" class="list" tabindex="0"><ActionList :rows="page.data.rows" /></div><p v-else-if="page.ready" class="text-secondary mb-0">{{ t('Approvals and payments are recorded here.', 'Idhini na malipo yanarekodiwa hapa.') }}</p></div>
        <AppModal v-if="open" wide :title="t('All actions', 'Hatua zote')" @close="open = false"><div class="d-grid gap-3 whole"><DateRange v-model="dates" /><input v-model="all.q" type="search" class="form-control" :placeholder="t('Search a name, person or action', 'Tafuta jina, mtu au hatua')" :aria-label="t('Search', 'Tafuta')"><div class="kinds"><button v-for="[k, name] in KINDS()" :key="k" type="button" class="btn btn-sm" :class="all.kind === k ? 'btn-dark' : 'btn-outline-primary'" :aria-pressed="all.kind === k" @click="all.kind = k">{{ name }}</button></div>
            <p v-if="all.problem" class="text-danger mb-0">{{ all.problem }}</p><ActionList :rows="all.rows" /><p v-if="!all.rows.length && !all.problem" class="mb-0">{{ all.busy ? t('Loading…', 'Inapakia…') : t('Nothing found.', 'Hakuna kilichopatikana.') }}</p><button v-if="all.more" type="button" class="btn btn-outline-primary" :disabled="all.busy" @click="read(true)">{{ t('Show older ones', 'Onyesha za zamani zaidi') }}</button></div></AppModal>
    </div>
</template>

<style scoped>
.top { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: .4rem; } .list { overflow-y: auto; max-height: 360px; } .kinds { display: flex; flex-wrap: wrap; gap: .5rem; } .whole { grid-template-columns: minmax(0, 1fr); }
@media (min-width: 992px) { /* as tall as the card beside it, never under about five lines; the list scrolls inside */ .latest { position: relative; } .some { min-height: 24rem; } .latest > .card-body { position: absolute; inset: 0; display: flex; flex-direction: column; padding-bottom: .4rem; } .list { max-height: none; flex: 1; min-height: 0; padding-right: .4rem; } }
</style>

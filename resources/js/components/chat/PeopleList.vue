<script setup>
import { onMounted, ref, watch } from 'vue';
import PersonRow from './PersonRow.vue';
import { request } from '../../store';
import { t } from '../../i18n';
/** Members or leaders to write to, thirty at a time. */
const props = defineProps({ leaders: Boolean, words: String }); defineEmits(['pick']);
const q = ref(props.words ?? ''); const people = ref([]); const more = ref(false); const page = ref(1); const problem = ref(''); const ready = ref(false); let turn = 0; let wait;
const load = async (n) => { const mine = ++turn; try { const r = await request('GET', `chat/people?page=${n}${props.leaders ? '&leaders=1' : ''}&q=${encodeURIComponent(q.value.trim())}`); if (mine !== turn) return; people.value = n === 1 ? r.people : [...people.value, ...r.people]; more.value = r.more; page.value = n; ready.value = true; problem.value = ''; } catch (e) { problem.value = e.message; } };
watch(q, () => { clearTimeout(wait); wait = setTimeout(() => load(1), 300); }); onMounted(() => load(1));
</script>

<template>
    <div class="d-grid gap-1"><input v-model="q" type="search" class="form-control mb-1" :placeholder="t('Search by name', 'Tafuta kwa jina')" :aria-label="t('Search by name', 'Tafuta kwa jina')">
        <button v-for="p in people" :key="p.id" type="button" class="row-btn" @click="$emit('pick', p.id)"><PersonRow :p="p" hours /></button>
        <p v-if="ready && !people.length" class="mb-0 p-2">{{ t('Nobody was found.', 'Hakuna aliyepatikana.') }}</p><p v-if="problem" class="text-danger mb-0">{{ problem }}</p><button v-if="more" type="button" class="btn btn-outline-primary mt-2" @click="load(page + 1)">{{ t('Show more', 'Onyesha zaidi') }}</button></div>
</template>

<style scoped>.row-btn { display: flex; width: 100%; padding: .5rem .4rem; border: 0; border-radius: .5rem; background: none; color: inherit; text-align: left; } .row-btn:hover { background: var(--c-soft); }</style>

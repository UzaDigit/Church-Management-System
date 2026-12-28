<script setup>
import { computed, ref } from 'vue';
import { store } from '../../store';
import { change } from '../../chat';
import { say } from '../../store';
import { t, tr } from '../../i18n';
/** Adds one person or many to a group. Only for administrators, who have the list of members already. */
const props = defineProps({ group: Object, here: Array }); const emit = defineEmits(['close', 'saved']);
const q = ref(''); const department = ref(null); const role = ref(null); const region = ref(null); const centre = ref(null); const chosen = ref(new Set()); const leader = ref(false); const busy = ref(false); const LIMIT = 100;
const all = computed(() => { const here = new Set(props.here); return store.state.members.filter((u) => u.status === 'active' && !here.has(u.id)); });
const regions = computed(() => [...new Set(all.value.map((u) => u.region).filter(Boolean))].sort());
const rows = computed(() => { const w = q.value.trim().toLowerCase(); return all.value.filter((u) => (!w || u.name.toLowerCase().includes(w)) && (!department.value || u.department_id === department.value) && (!role.value || (role.value === 'leaders' ? u.role !== 'member' : u.role === 'member')) && (!region.value || u.region === region.value) && (!centre.value || u.centre_id === centre.value)); });
const full = computed(() => rows.value.length > 0 && rows.value.every((u) => chosen.value.has(u.id)));
const flip = (id) => { const s = new Set(chosen.value); s.delete(id) || s.add(id); chosen.value = s; }; const flipAll = () => { const s = new Set(chosen.value); const off = full.value; rows.value.forEach((u) => (off ? s.delete(u.id) : s.add(u.id))); chosen.value = s; };
const save = async () => { busy.value = true; try { await change('POST', `${props.group.id}/members`, { ids: [...chosen.value], leader: leader.value }); emit('saved'); } catch (e) { say(e.message); } finally { busy.value = false; } };
</script>

<template>
    <AppModal wide :title="t(`Add people to ${group.name}`, `Ongeza watu kwenye ${group.name}`)" @close="$emit('close')"><form class="d-grid gap-3" @submit.prevent="save">
        <div class="filters"><input v-model="q" type="search" class="form-control" :placeholder="t('Search by name', 'Tafuta kwa jina')" :aria-label="t('Search by name', 'Tafuta kwa jina')">
            <select v-model="department" class="form-select" :aria-label="t('Department', 'Idara')"><option :value="null">{{ t('All departments', 'Idara zote') }}</option><option v-for="d in store.state.departments" :key="d.id" :value="d.id">{{ tr(d) }}</option></select>
            <select v-model="role" class="form-select" :aria-label="t('Role', 'Nafasi')"><option :value="null">{{ t('Leaders and members', 'Viongozi na wanachama') }}</option><option value="leaders">{{ t('Leaders', 'Viongozi') }}</option><option value="members">{{ t('Members', 'Wanachama') }}</option></select>
            <select v-model="region" class="form-select" :aria-label="t('Region', 'Mkoa')"><option :value="null">{{ t('All regions', 'Mikoa yote') }}</option><option v-for="r in regions" :key="r">{{ r }}</option></select>
            <select v-if="store.state.centres.length" v-model="centre" class="form-select" :aria-label="t('Centre', 'Kituo')"><option :value="null">{{ t('All centres', 'Vituo vyote') }}</option><option v-for="c in store.state.centres" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
        <label class="every"><input type="checkbox" class="form-check-input" :checked="full" :disabled="!rows.length" @change="flipAll"><b>{{ t(`All ${rows.length} on this list`, `Wote ${rows.length} kwenye orodha hii`) }}</b></label>
        <div class="people"><label v-for="u in rows.slice(0, LIMIT)" :key="u.id"><input type="checkbox" class="form-check-input" :checked="chosen.has(u.id)" @change="flip(u.id)"><span>{{ u.name }}<small>{{ [tr(store.state.departments.find((d) => d.id === u.department_id)), u.region].filter(Boolean).join(' · ') }}</small></span></label></div><p v-if="rows.length > LIMIT" class="small mb-0">{{ t(`The first ${LIMIT} are shown. Use the search or a filter to see the others.`, `${LIMIT} wa kwanza wanaonyeshwa. Tafuta au chuja kuona wengine.`) }}</p><p v-if="!rows.length" class="mb-0">{{ t('Nobody fits, or everyone is already in the group.', 'Hakuna anayelingana, au wote tayari wako kwenye kikundi.') }}</p>
        <label class="d-flex"><input v-model="leader" type="checkbox" class="form-check-input"> {{ t('Add them as leaders of this group', 'Waongeze kama viongozi wa kikundi hiki') }}</label>
        <button class="btn btn-primary" :disabled="!chosen.size || busy">{{ t(`Add ${chosen.size}`, `Ongeza ${chosen.size}`) }}</button></form></AppModal>
</template>

<style scoped>.filters { display: grid; gap: .5rem; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); } .every { display: flex; padding: .4rem .2rem; } .people { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); max-height: 44vh; overflow-y: auto; border-block: 1px solid var(--c-line); } .people label { display: flex; align-items: center; min-height: 48px; padding: .3rem .2rem; cursor: pointer; } .people span { display: grid; line-height: 1.2; } .people small { color: var(--t-dim); }</style>

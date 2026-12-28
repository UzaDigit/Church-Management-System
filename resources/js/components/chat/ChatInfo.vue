<script setup>
import { computed, ref } from 'vue';
import Icon from '../Icon.vue';
import MoreMenu from '../MoreMenu.vue';
import PersonRow from './PersonRow.vue';
import GroupForm from './GroupForm.vue';
import MemberPicker from './MemberPicker.vue';
import { change, chat, find, line, loadList, refreshInfo, tone } from '../../chat';
import { ask, me, say } from '../../store';
import { word } from '../../labels';
import { t } from '../../i18n';
/** About a conversation: alerts, members, who leads, and what a leader or administrator may do. */
const props = defineProps({ id: Number }); const emit = defineEmits(['close', 'write', 'jump', 'gone']);
const info = computed(() => chat.rooms[props.id]?.info); const editing = ref(false); const adding = ref(false); const q = ref('');
const members = computed(() => { const w = q.value.trim().toLowerCase(); return (info.value?.members ?? []).filter((p) => !w || p.name.toLowerCase().includes(w)); });
const run = async (method, url, body) => { try { await change(method, url, body); } catch (e) { say(e.message); return false; } await Promise.all([refreshInfo(props.id), loadList()]).catch(() => {}); return true; };
const mute = (e) => run('POST', `${props.id}/mute`, { for: e.target.value });
const block = async (on) => { if (!on || await ask(t(`Block ${info.value.name}? You will not be able to write to each other alone.`, `Umzuie ${info.value.name}? Hamtaweza kuandikiana faraghani.`))) run('POST', `block/${info.value.person.id}`, { on }); };
const leave = async () => { if (await ask(t(`Leave ${info.value.name}?`, `Utoke kwenye ${info.value.name}?`)) && await run('POST', `${props.id}/leave`)) emit('gone'); };
const remove = async (p) => { if (await ask(t(`Remove ${p.name} from this group?`, `Umwondoe ${p.name} kwenye kikundi hiki?`))) run('DELETE', `${props.id}/members/${p.id}`); };
const may = (p) => p.id !== me.value.id && info.value.leads && (info.value.admin || p.role !== 'leader');
</script>

<template>
    <aside class="info" :aria-label="t('About this chat', 'Kuhusu mazungumzo haya')"><header><b>{{ t('About this chat', 'Kuhusu mazungumzo haya') }}</b><button type="button" :aria-label="t('Close', 'Funga')" @click="$emit('close')"><Icon name="close" :size="18" /></button></header>
        <div v-if="info" class="in">
            <div class="top"><Avatar :name="info.type === 'announcement' ? 'KDTC' : info.name" :src="info.type === 'announcement' ? '/logo.png' : info.picture" :tone="tone(info.name)" :size="104" /><h2 class="h4 mb-0">{{ info.type === 'announcement' ? t('All members', 'Wanachama wote') : info.name }}</h2><span v-if="info.type === 'group'" class="badge b-plain">{{ word('groups', info.purpose) }}</span><span v-if="info.closed" class="badge b-no">{{ t('Closed', 'Kimefungwa') }}</span></div>
            <p v-if="info.description" class="words mb-0">{{ info.description }}</p><p v-if="info.type === 'announcement'" class="mb-0">{{ t('Messages for every member of KDTC.', 'Ujumbe kwa kila mwanachama wa KDTC.') }}</p>
            <PersonRow v-if="info.person" :p="info.person" hours />
            <div><label class="form-label" for="chat-mute">{{ t('Alerts from this chat', 'Taarifa za mazungumzo haya') }}</label><select id="chat-mute" class="form-select" :value="info.muted ? 'on' : 'off'" @change="mute"><option value="off">{{ t('On', 'Zimewashwa') }}</option><option v-if="info.muted" value="on" disabled>{{ t('Off now', 'Zimezimwa sasa') }}</option><option value="hour">{{ t('Off for 1 hour', 'Zima kwa saa 1') }}</option><option value="night">{{ t('Off for 8 hours', 'Zima kwa saa 8') }}</option><option value="always">{{ t('Off always', 'Zima daima') }}</option></select></div>
            <div v-if="info.leads && info.type === 'group'" class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-sm btn-outline-primary" @click="editing = true">{{ t('Change the group', 'Badili kikundi') }}</button><button v-if="info.admin" type="button" class="btn btn-sm btn-primary" @click="adding = true">{{ t('Add people', 'Ongeza watu') }}</button></div>
            <section v-if="info.requests?.length"><h3 class="h5">{{ t('Asking to join', 'Wanaomba kujiunga') }}</h3><div v-for="r in info.requests" :key="r.id" class="list-row"><b>{{ r.name }}</b><div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-primary" @click="run('POST', `${id}/requests/${r.id}`, { yes: true })">{{ t('Accept', 'Kubali') }}</button><button type="button" class="btn btn-sm btn-outline-danger" @click="run('POST', `${id}/requests/${r.id}`, { yes: false })">{{ t('Decline', 'Kataa') }}</button></div></div></section>
            <section v-if="info.pinned.length"><h3 class="h5">{{ t('Pinned', 'Zilizobandikwa') }}</h3><button v-for="m in info.pinned" :key="m.id" type="button" class="pin" @click="$emit('jump', m.id)"><b>{{ m.name }}</b><span>{{ line(m) }}</span></button></section>
            <section v-if="info.members"><h3 class="h5">{{ t(`Members, ${info.members.length}`, `Wanachama ${info.members.length}`) }}</h3><input v-if="info.members.length > 12" v-model="q" type="search" class="form-control mb-2" :placeholder="t('Search by name', 'Tafuta kwa jina')" :aria-label="t('Search by name', 'Tafuta kwa jina')">
                <div v-for="p in members" :key="p.id" class="person"><PersonRow :p="p"><span class="d-flex flex-wrap gap-1"><span v-if="p.role === 'leader'" class="badge b-wait">{{ t('Leads this group', 'Anaongoza kikundi') }}</span><span v-if="p.silenced" class="badge b-no">{{ t('Cannot write', 'Hawezi kuandika') }}</span></span></PersonRow>
                    <MoreMenu v-if="p.id !== me.id" :about="p.name"><button type="button" @click="$emit('write', p.id)">{{ t('Write alone', 'Mwandikie faraghani') }}</button>
                        <template v-if="may(p)"><button v-if="info.admin" type="button" @click="run('PUT', `${id}/members/${p.id}/leader`, { on: p.role !== 'leader' })">{{ p.role === 'leader' ? t('No longer leads this group', 'Aache kuongoza kikundi') : t('Make a leader of this group', 'Mfanye kiongozi wa kikundi') }}</button>
                            <button v-if="p.silenced" type="button" @click="run('PUT', `${id}/members/${p.id}/silence`, { for: 'off' })">{{ t('Let them write again', 'Mruhusu kuandika tena') }}</button><template v-else-if="p.role !== 'leader'"><button type="button" @click="run('PUT', `${id}/members/${p.id}/silence`, { for: 'day' })">{{ t('Stop from writing for 1 day', 'Mzuie kuandika siku 1') }}</button><button type="button" @click="run('PUT', `${id}/members/${p.id}/silence`, { for: 'week' })">{{ t('Stop from writing for 1 week', 'Mzuie kuandika wiki 1') }}</button><button type="button" @click="run('PUT', `${id}/members/${p.id}/silence`, { for: 'always' })">{{ t('Stop from writing until allowed', 'Mzuie kuandika hadi aruhusiwe') }}</button></template>
                            <button type="button" class="bad" @click="remove(p)">{{ t('Remove from the group', 'Mwondoe kwenye kikundi') }}</button></template></MoreMenu></div></section>
            <button v-if="info.type === 'group'" type="button" class="btn btn-outline-danger" @click="leave">{{ t('Leave this group', 'Toka kwenye kikundi') }}</button>
            <button v-if="info.type === 'direct' && info.person" type="button" class="btn" :class="info.person.blocked ? 'btn-outline-primary' : 'btn-outline-danger'" @click="block(!info.person.blocked)">{{ info.person.blocked ? t('Unblock', 'Ondoa zuio') : t('Block this person', 'Mzuie mtu huyu') }}</button>
        </div>
        <GroupForm v-if="editing" :group="info" :all="info.admin" @close="editing = false" @saved="editing = false; refreshInfo(id); loadList()" /><MemberPicker v-if="adding" :group="info" :here="info.members.map((p) => p.id)" @close="adding = false" @saved="adding = false; refreshInfo(id)" />
    </aside>
</template>

<style scoped>.info { display: flex; flex-direction: column; min-height: 0; height: 100%; background: var(--c-card); } header { display: flex; align-items: center; justify-content: space-between; padding: .45rem .5rem .45rem 1rem; min-height: 60px; border-bottom: 1px solid var(--c-line); } header button { width: 44px; height: 44px; border: 0; border-radius: 50%; background: none; color: inherit; } header button:hover { background: var(--c-soft); } .in { flex: 1; min-height: 0; overflow-y: auto; display: grid; align-content: start; gap: 1.1rem; padding: 1rem; } .top { display: grid; justify-items: center; gap: .5rem; text-align: center; } .person { display: flex; align-items: center; gap: .3rem; padding: .45rem 0; border-top: 1px solid var(--c-line); } .pin { display: grid; width: 100%; padding: .5rem .2rem; border: 0; border-top: 1px solid var(--c-line); background: none; color: inherit; text-align: left; } .pin span { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }</style>

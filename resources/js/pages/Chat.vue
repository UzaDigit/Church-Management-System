<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Icon from '../components/Icon.vue';
import ChatInfo from '../components/chat/ChatInfo.vue';
import ChatMe from '../components/chat/ChatMe.vue';
import ChatRoom from '../components/chat/ChatRoom.vue';
import PeopleList from '../components/chat/PeopleList.vue';
import { change, chat, isOn, line, loadList, typingWords } from '../chat';
import { can, me, request, say } from '../store';
import { clock, date, t, today } from '../i18n';
/** The chat: the list, the conversation, and what it is about. On a phone one of them at a time. */
const route = useRoute(); const router = useRouter(); const id = computed(() => Number(route.params.id) || null); const at = computed(() => Number(route.query.m) || null);
const tab = ref('all'); const q = ref(''); const found = ref([]); const info = ref(false); const mine = ref(false); const fresh = ref(false); const problem = ref('');
const load = () => loadList().then(() => { problem.value = ''; }, (e) => { problem.value = e.message; }); onMounted(() => { chat.here = true; load(); }); onBeforeUnmount(() => { chat.here = false; });
watch(id, () => { if (!wide()) info.value = false; }); const wide = () => matchMedia('(min-width: 1200px)').matches;
const TABS = computed(() => [['all', t('All', 'Zote')], ['unread', t('Unread', 'Hazijasomwa')], ['groups', t('Groups', 'Vikundi')], ['leaders', t('Leaders', 'Viongozi')]]);
const title = (c) => (c.type === 'announcement' ? t('KDTC announcements', 'Matangazo ya KDTC') : c.name);
const rows = computed(() => { const w = q.value.trim().toLowerCase(); return chat.conversations.filter((c) => (tab.value !== 'unread' || c.unread || c.id === id.value) && (tab.value !== 'groups' || c.type !== 'direct') && (!w || title(c)?.toLowerCase().includes(w))); });
const unread = computed(() => chat.conversations.filter((c) => c.unread).length);
const when = (s) => { const d = new Date(s * 1000); const day = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; return day === today() ? clock(`${d.getHours()}:${d.getMinutes()}`) : date(day).replace(/ \d{4}$/, ''); };
const preview = (c) => typingWords(c.id, c.type === 'direct') || (!c.last ? (c.type === 'direct' ? t('No messages yet', 'Bado hakuna ujumbe') : '') : `${c.last.type === 'system' ? '' : c.last.user_id === me.value.id ? t('You: ', 'Wewe: ') : c.type === 'direct' ? '' : `${c.last.name ?? ''}: `}${line(c.last)}`);
const open = (n, m = null) => router.push({ name: 'chat', params: { id: n }, query: m ? { m } : {} });
const write = async (user) => { try { const r = await change('POST', 'direct', { user_id: user }); fresh.value = false; await loadList(); open(r.id); } catch (e) { say(e.message); } };
const announce = async () => { try { const r = await change('POST', 'all-members'); fresh.value = false; await loadList(); open(r.id); } catch (e) { say(e.message); } };
const join = async (g) => { try { await change('POST', `${g.id}/ask`); await loadList(); } catch (e) { say(e.message); } };
let wait; let turn = 0;
watch(q, (w) => { clearTimeout(wait); found.value = []; if (w.trim().length < 2) return; wait = setTimeout(async () => { const n = ++turn; try { const r = await request('GET', `chat/search?q=${encodeURIComponent(w.trim())}`); if (n === turn && q.value === w) found.value = r.found; } catch { /* the names are still there */ } }, 400); });
const of = (f) => { const c = chat.conversations.find((x) => x.id === f.c); return c ? title(c) : ''; };
</script>

<template>
    <div class="chat" :class="{ one: id, pane: info && id }">
        <section class="side-list" :aria-label="t('Conversations', 'Mazungumzo')">
            <div class="head"><h1 class="h4 mb-0">{{ t('Chat', 'Mazungumzo') }}</h1><span class="flex-grow-1"></span><button type="button" class="round" :aria-label="t('My chat settings', 'Mipangilio yangu ya mazungumzo')" :disabled="!chat.ready" @click="mine = true"><Icon name="gear" :size="20" /></button><button type="button" class="btn btn-sm btn-primary" @click="fresh = true">{{ t('New chat', 'Anza mazungumzo') }}</button></div>
            <div class="px-2 pb-2"><input v-model="q" type="search" class="form-control" :placeholder="t('Search people, groups and messages', 'Tafuta watu, vikundi na ujumbe')" :aria-label="t('Search people, groups and messages', 'Tafuta watu, vikundi na ujumbe')"></div>
            <div class="tabs-row" role="group" :aria-label="t('Show', 'Onyesha')"><button v-for="[k, l] in TABS" :key="k" type="button" :aria-pressed="tab === k" @click="tab = k">{{ l }}<i v-if="k === 'unread' && unread" class="num">{{ unread }}</i></button></div>
            <div class="scroll"><p v-if="problem" class="text-danger p-3 mb-0">{{ problem }} <button type="button" class="btn btn-link p-0" @click="load">{{ t('Try again', 'Jaribu tena') }}</button></p>
                <div v-if="tab === 'leaders'" class="p-2"><PeopleList leaders @pick="write" /></div>
                <template v-else>
                    <button v-if="can.announce && !q && tab !== 'unread'" type="button" class="tell" @click="announce"><Icon name="announce" :size="20" />{{ t('Write to all members', 'Waandikie wanachama wote') }}</button>
                    <button v-for="c in rows" :key="c.id" type="button" class="item" :class="{ on: c.id === id, news: c.unread }" @click="open(c.id)"><span class="face"><Avatar :name="title(c) ?? '?'" :src="c.type === 'announcement' ? '/logo.png' : c.picture" :size="50" /><i v-if="c.person && isOn(c.person.id)" :title="t('online', 'yupo mtandaoni')"></i></span>
                        <span class="mid"><span class="top"><b>{{ title(c) }}</b><time>{{ when(c.at) }}</time></span><span class="low"><span :class="{ live: typingWords(c.id, true) }">{{ preview(c) }}</span><Icon v-if="c.muted" name="quiet" :aria-label="t('Alerts are off', 'Taarifa zimezimwa')" /><i v-if="c.unread" class="num" :class="{ quiet: c.muted }">{{ c.unread }}</i></span></span></button>
                    <p v-if="chat.ready && !rows.length && !found.length" class="p-3 mb-0">{{ q ? t('Nothing was found.', 'Hakuna kilichopatikana.') : tab === 'unread' ? t('You have read everything.', 'Umesoma zote.') : tab === 'groups' ? t('You are not in a group yet.', 'Bado huna kikundi.') : t('Press New chat to write to a leader or member.', 'Bonyeza Anza mazungumzo kumwandikia kiongozi au mwanachama.') }}</p><p v-if="!chat.ready && !problem" class="p-3 mb-0">{{ t('Opening…', 'Inafungua…') }}</p>
                    <template v-if="found.length"><h2 class="cap">{{ t('Messages', 'Ujumbe') }}</h2><button v-for="f in found" :key="f.id" type="button" class="item" @click="open(f.c, f.id)"><span class="mid"><span class="top"><b>{{ of(f) }}</b><time>{{ when(f.at) }}</time></span><span class="low"><span>{{ f.name }}: {{ line(f) }}{{ f.file && !f.text ? ` ${f.file}` : '' }}</span></span></span></button></template>
                    <template v-if="!q && tab !== 'unread' && chat.join.length"><h2 class="cap">{{ t('Groups you may join', 'Vikundi unavyoweza kujiunga') }}</h2><div v-for="g in chat.join" :key="g.id" class="item"><Avatar :name="g.name" :src="g.picture" :size="50" /><span class="mid"><b>{{ g.name }}</b><span class="wrap">{{ g.description || t(`${g.members} members`, `Wanachama ${g.members}`) }}</span></span><button type="button" class="btn btn-sm btn-outline-primary" :disabled="g.asked" @click="join(g)">{{ g.asked ? t('Asked', 'Umeomba') : t('Ask to join', 'Omba kujiunga') }}</button></div></template>
                </template></div>
        </section>
        <ChatRoom v-if="id" :id="id" :at="at" class="mid-room" @back="router.push({ name: 'chat' })" @info="info = !info" /><div v-else class="none"><Icon name="chat" :size="54" /><p>{{ t('Choose a conversation, or start a new one.', 'Chagua mazungumzo, au anza mapya.') }}</p></div>
        <ChatInfo v-if="info && id" :id="id" class="about-pane" @close="info = false" @write="write" @jump="(m) => { if (!wide()) info = false; open(id, m); }" @gone="info = false; router.push({ name: 'chat' })" />
        <AppModal v-if="fresh" :title="t('Who do you want to write to?', 'Unataka kumwandikia nani?')" @close="fresh = false"><button v-if="can.announce" type="button" class="all" @click="announce"><span><Icon name="people" :size="24" /></span><span><b>{{ t('All members', 'Wanachama wote') }}</b><small>{{ t('Everyone in KDTC gets your message', 'Kila mtu wa KDTC atapata ujumbe wako') }}</small></span></button><PeopleList @pick="write" /></AppModal><ChatMe v-if="mine" @close="mine = false" />
    </div>
</template>

<style scoped>
.chat { flex: 1; min-height: 0; display: grid; grid-template-columns: minmax(0, 1fr); grid-template-rows: minmax(0, 1fr); } .chat > * { min-height: 0; } .side-list { display: flex; flex-direction: column; background: var(--c-card); } .head { display: flex; align-items: center; gap: .2rem; padding: .7rem .7rem .6rem .9rem; } .round { width: 44px; height: 44px; display: grid; place-items: center; border: 0; border-radius: 50%; background: none; color: inherit; } .round:hover { background: var(--c-soft); }
.tabs-row { display: flex; gap: .15rem; padding: 0 .5rem; border-bottom: 1px solid var(--c-line); overflow-x: auto; scrollbar-width: none; } .tabs-row button { flex: 1 0 auto; min-height: 44px; padding: 0 .55rem; border: 0; border-bottom: 3px solid transparent; background: none; color: var(--t-dim); font-weight: 700; white-space: nowrap; } .tabs-row [aria-pressed='true'] { color: var(--t-deep); border-color: var(--k-gold); } i.num { display: inline-block; min-width: 22px; margin-left: .3rem; padding: 0 6px; border-radius: 99px; background: var(--k-gold); color: var(--k-ink); font-style: normal; font-size: .85rem; font-weight: 800; text-align: center; } i.quiet { background: var(--c-track); color: var(--t-dim); }
.scroll { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; } .item, .tell { display: flex; align-items: center; gap: .7rem; width: 100%; padding: .6rem .8rem; border: 0; border-bottom: 1px solid var(--c-line); background: none; color: inherit; text-align: left; } button.item:hover, .tell:hover { background: var(--c-soft); } .item.on { background: var(--c-wash); } .tell { min-height: 48px; font-weight: 800; color: var(--t-act); } .face { position: relative; flex: none; } .face i { position: absolute; right: 1px; bottom: 1px; width: 14px; height: 14px; border-radius: 50%; background: #2fa36b; border: 2px solid var(--c-card); }
.mid { flex: 1; min-width: 0; display: grid; line-height: 1.35; } .top, .low { display: flex; align-items: center; gap: .5rem; min-width: 0; } .top b, .low > span:first-child { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .top time { font-size: .88rem; color: var(--t-dim); } .low, .wrap { color: var(--t-dim); } .low .live { color: var(--t-act); font-weight: 700; } .news .low > span:first-child { color: var(--t-deep); font-weight: 700; } .item > .btn, .head .btn { white-space: nowrap; flex: none; } .cap { margin: 0; padding: 1rem .9rem .4rem; font-size: 1rem; } .none { display: none; }
.one .side-list { display: none; } .pane .mid-room { display: none; }
@media (min-width: 992px) { .chat { grid-template-columns: 340px minmax(0, 1fr); } .one .side-list { display: flex; } .side-list { border-right: 1px solid var(--c-line); } .none { display: grid; place-content: center; justify-items: center; gap: 1rem; color: var(--t-dim); } }
@media (min-width: 1200px) { .pane .mid-room { display: flex; } .pane { grid-template-columns: 340px minmax(0, 1fr) 320px; } .about-pane { border-left: 1px solid var(--c-line); } }
.all { display: flex; align-items: center; gap: .7rem; width: 100%; margin-bottom: .8rem; padding: .6rem .4rem; border: 0; border-radius: .6rem; background: var(--c-wash); color: inherit; text-align: left; } .all > span:first-child { width: 44px; height: 44px; flex: none; display: grid; place-items: center; border-radius: 50%; background: var(--k-act); color: #fff; } .all > span:last-child { display: grid; } .all small { color: var(--t-dim); }
</style>

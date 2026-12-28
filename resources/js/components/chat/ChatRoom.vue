<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Icon from '../Icon.vue';
import ChatBubble from './ChatBubble.vue';
import ChatCompose from './ChatCompose.vue';
import { change, chat, deliver, find, forget, line, more, openRoom, read, seenWords, tone, typingWords } from '../../chat';
import { ask, me, request, say, serverNow, useForm } from '../../store';
import { choices } from '../../labels';
import { date, t, today, weekday } from '../../i18n';
/** One conversation: its messages and the place to write. */
const props = defineProps({ id: Number, at: Number }); const emit = defineEmits(['back', 'info', 'write']);
const room = computed(() => chat.rooms[props.id]); const info = computed(() => room.value?.info); const c = computed(() => find(props.id));
const list = ref(null); const compose = ref(null); const problem = ref(''); const low = ref(true); const fresh = ref(null); const lit = ref(null); const over = ref(false);
const reply = ref(null); const edit = ref(null); const menu = ref(null); const picture = ref(null); const reporting = ref(null); const seeking = ref(false); const q = ref(''); const found = ref(null);

const down = (smooth = false) => nextTick(() => list.value?.scrollTo({ top: list.value.scrollHeight, behavior: smooth ? 'smooth' : 'auto' }));
const near = () => { const l = list.value; return !l || l.scrollHeight - l.scrollTop - l.clientHeight < 90; };
async function open(around = null) {
    problem.value = ''; fresh.value = null; const id = props.id; const n = c.value?.unread ?? 0;
    if (room.value && !around) { await nextTick(); down(); }
    try {
        await openRoom(id, around); if (id !== props.id) return; await nextTick();
        if (around) return show(around);
        const news = room.value.messages.filter((m) => m.user_id !== me.value.id && m.type !== 'system' && m.id); fresh.value = n ? news.at(-Math.min(n, news.length))?.id ?? null : null;
        await nextTick(); const mark = list.value?.querySelector('.new'); if (mark && n > 3) mark.scrollIntoView({ block: 'start' }); else down();
        room.value.fresh = true; low.value = near(); if (low.value || n) read(id);
    } catch (e) { if (id === props.id) problem.value = e.status === 404 ? t('This conversation is not yours, or it was deleted.', 'Mazungumzo haya si yako, au yamefutwa.') : e.message; }
}
const show = async (id) => { lit.value = id; await nextTick(); list.value?.querySelector(`[data-id="${id}"]`)?.scrollIntoView({ block: 'center' }); setTimeout(() => { lit.value = null; }, 2500); };
const jump = (id) => { seeking.value = false; if (room.value?.messages.some((m) => m.id === id)) show(id); else open(id); };
watch(() => props.id, (id) => { chat.open = id; reply.value = edit.value = menu.value = null; seeking.value = false; found.value = null; q.value = ''; open(props.at || null); if (chat.toast?.id === id) chat.toast = null; }, { immediate: true });
watch(() => props.at, (at) => { if (at) jump(at); });
watch(() => room.value?.messages.length, (n, old) => { if (!old || n <= old) return; if (low.value || !room.value.messages.at(-1)?.id) { down(true); setTimeout(() => read(props.id), 150); } });
const scrolled = async () => {
    const l = list.value; low.value = near() && !room.value.newer; if (low.value) read(props.id); if (room.value.busy) return;
    if (l.scrollTop < 250 && room.value.older) { const before = l.scrollHeight - l.scrollTop; await more(room.value, props.id, 'before').catch(() => {}); await nextTick(); l.scrollTop = l.scrollHeight - before; } else if (room.value.newer && l.scrollHeight - l.scrollTop - l.clientHeight < 250) await more(room.value, props.id, 'after').catch(() => {});
};
// The newest stays in sight when the place to write grows, or a reaction or picture makes a message taller.
const grown = new ResizeObserver(() => { if (low.value && !room.value?.newer && list.value) list.value.scrollTop = list.value.scrollHeight; });
watch(() => [list.value, props.id, room.value?.messages.length], () => { grown.disconnect(); if (list.value) [list.value, ...list.value.querySelectorAll('.of-day')].forEach((x) => grown.observe(x)); }, { flush: 'post' }); onBeforeUnmount(() => grown.disconnect());
const latest = () => { if (room.value.newer) open(); else down(true); };
const visible = () => { if (!document.hidden && low.value) read(props.id); };
onMounted(() => document.addEventListener('visibilitychange', visible)); onBeforeUnmount(() => { document.removeEventListener('visibilitychange', visible); chat.open = null; });

const names = computed(() => Object.fromEntries((info.value?.members ?? []).map((p) => [p.id, p.name])));
const day = (s) => { const d = new Date(s * 1000); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const dayWords = (d) => { const y = new Date(); y.setDate(y.getDate() - 1); return d === today() ? t('Today', 'Leo') : d === day(y / 1000) ? t('Yesterday', 'Jana') : `${weekday(d)}, ${date(d)}`; };
const rows = computed(() => (room.value?.messages ?? []).map((m, i, all) => { const p = all[i - 1]; const d = day(m.at); return { m, day: !p || day(p.at) !== d ? d : null, first: !p || p.user_id !== m.user_id || p.type === 'system' || m.at - p.at > 600 || day(p.at) !== d }; }));
const days = computed(() => rows.value.reduce((all, r) => { if (r.day || !all.length) all.push({ day: r.day, rows: [] }); all.at(-1).rows.push(r); return all; }, []));
const answer = (m) => { if (!info.value.why_not) { edit.value = null; reply.value = m; } };
const group = computed(() => info.value?.type !== 'direct');
const readers = (m) => (info.value?.type === 'group' ? info.value.members.filter((p) => p.id !== me.value.id && p.read >= m.id) : []);
const mark = (m) => { if (!m.id) return 'sending'; if (info.value?.type === 'direct') return m.id <= (c.value?.read ?? info.value.read ?? 0) ? 'read' : m.id <= (c.value?.delivered ?? info.value.delivered ?? 0) ? 'delivered' : 'sent'; const all = (info.value?.members?.length ?? 1) - 1; return all > 0 && readers(m).length >= all ? 'read' : 'sent'; };

const REACT = { pray: ['🙏', () => t('Praying', 'Naomba')], heart: ['❤️', () => t('Love', 'Upendo')], like: ['👍', () => t('Good', 'Vizuri')], amen: ['AMEN', () => t('Amen', 'Amina')] };
const run = async (method, url, body) => { try { return await change(method, url, body); } catch (e) { say(e.message); return null; } };
const react = (m, k) => { menu.value = null; run('POST', `messages/${m.id}/react`, { reaction: m.reactions[k]?.includes(me.value.id) ? null : k }); };
const young = (m, minutes) => serverNow() / 1000 - m.at < minutes * 60;
const can = computed(() => { const m = menu.value; if (!m) return {}; const own = m.user_id === me.value.id; const writes = !info.value.why_not; const leads = group.value && info.value.leads; return { reply: writes, react: writes || group.value, copy: !!m.text, edit: own && m.type === 'text' && writes && young(m, chat.edit), remove: (own && (young(m, chat.delete) || leads)) || leads, pin: leads, report: !own, save: ['image', 'file'].includes(m.type) }; });
const pick = (what) => { const m = menu.value; menu.value = null; if (what === 'reply') { edit.value = null; reply.value = m; } if (what === 'edit') { reply.value = null; edit.value = m; } if (what === 'copy') navigator.clipboard.writeText(m.text).then(() => say(t('Copied', 'Umenakiliwa')), () => {}); if (what === 'pin') run('POST', `messages/${m.id}/pin`, { on: !m.pinned }); if (what === 'report') { report.reset(); reporting.value = m; } };
const remove = async () => { const m = menu.value; menu.value = null; if (await ask(t('Delete this message for everyone?', 'Ufute ujumbe huu kwa wote?'))) run('DELETE', `messages/${m.id}`); };
const report = useForm({ reason: null, note: '', context: false });
const sendReport = async () => { const r = await report.send('POST', `chat/messages/${reporting.value.id}/report`); if (r) reporting.value = null; };

let wait; let turn = 0;
watch(q, (w) => { clearTimeout(wait); if (w.trim().length < 2) { found.value = null; return; } wait = setTimeout(async () => { const mine = ++turn; try { const r = await request('GET', `chat/search?in=${props.id}&q=${encodeURIComponent(w.trim())}`); if (mine === turn) found.value = r.found; } catch (e) { say(e.message); } }, 350); });
const under = computed(() => typingWords(props.id, !group.value) || (info.value?.type === 'direct' ? (info.value.person?.open === false ? t('Not available now', 'Hapatikani kwa sasa') : seenWords(info.value.person)) : info.value?.type === 'announcement' ? t('For everyone in KDTC', 'Kwa wote wa KDTC') : info.value ? t(`${info.value.members.length} members`, `Wanachama ${info.value.members.length}`) : ''));
const title = computed(() => (c.value?.type ?? info.value?.type) === 'announcement' ? t('All members', 'Wanachama wote') : info.value?.name ?? c.value?.name ?? '');
const dropped = (e) => { over.value = false; if (chat.files && !info.value?.why_not && e.dataTransfer.files.length) compose.value?.files(e.dataTransfer.files); };
</script>

<template>
    <section class="room" :aria-label="title" @dragover.prevent="over = true" @dragleave.self="over = false" @drop.prevent="dropped">
        <header><button type="button" class="round d-lg-none" :aria-label="t('Back to the list', 'Rudi kwenye orodha')" @click="$emit('back')"><Icon name="back" :size="22" /></button>
            <button type="button" class="name" :disabled="!info" @click="$emit('info')"><Avatar :name="title" :src="info?.picture ?? c?.picture ?? ((c?.type ?? info?.type) === 'announcement' ? '/logo.png' : null)" :tone="tone(title)" :size="42" /><span><b>{{ title }}</b><small :class="{ live: typingWords(id, true) }">{{ under }}</small></span></button>
            <button type="button" class="round" :aria-label="t('Search this chat', 'Tafuta kwenye mazungumzo haya')" :aria-expanded="seeking" @click="seeking = !seeking"><Icon name="search" :size="19" /></button><button type="button" class="round" :aria-label="t('About this chat', 'Kuhusu mazungumzo haya')" @click="$emit('info')"><Icon name="info" :size="21" /></button></header>
        <div v-if="seeking" class="seek"><input v-model="q" type="search" class="form-control" autofocus :placeholder="t('Search this chat', 'Tafuta kwenye mazungumzo haya')" :aria-label="t('Search this chat', 'Tafuta kwenye mazungumzo haya')"><ul v-if="found"><li v-for="f in found" :key="f.id"><button type="button" @click="jump(f.id)"><b>{{ f.name }}</b> <small>{{ date(day(f.at)) }}</small><span>{{ line(f) || f.file }}</span></button></li><li v-if="!found.length" class="p-2">{{ t('Nothing was found.', 'Hakuna kilichopatikana.') }}</li></ul></div>
        <button v-if="info?.pinned.length" type="button" class="pinned" @click="jump(info.pinned[0].id)"><Icon name="pin" /><span>{{ line(info.pinned[0]) }}</span><small v-if="info.pinned.length > 1">{{ t(`${info.pinned.length} pinned`, `${info.pinned.length} zimebandikwa`) }}</small></button>
        <div v-if="problem" class="empty"><p>{{ problem }}</p><button type="button" class="btn btn-outline-primary" @click="open()">{{ t('Try again', 'Jaribu tena') }}</button></div>
        <div v-else-if="!room" class="empty" role="status">{{ t('Opening…', 'Inafungua…') }}</div>
        <div v-else ref="list" class="list" role="log" aria-live="polite" tabindex="0" @scroll.passive="scrolled">
            <div class="push"></div><p v-if="room.older" class="note">{{ t('Loading older messages…', 'Inapakia ujumbe wa zamani…') }}</p>
            <p v-else-if="info?.type === 'direct'" class="note"><Icon name="lock" /> {{ t('Only the two of you see this chat. Administrators see a message only when one of you reports it.', 'Ninyi wawili tu ndio mnaoona mazungumzo haya. Wasimamizi wanaona ujumbe pale tu mmoja wenu anapouripoti.') }}</p>
            <p v-if="!room.messages.length" class="note">{{ t('No messages yet.', 'Bado hakuna ujumbe.') }}</p>
            <div v-for="g in days" :key="g.day" class="of-day"><div v-if="g.day" class="day"><span>{{ dayWords(g.day) }}</span></div><template v-for="r in g.rows" :key="r.m.client_id ?? r.m.id"><div v-if="r.m.id && r.m.id === fresh" class="new"><span>{{ t('New messages', 'Ujumbe mpya') }}</span></div>
                <ChatBubble :data-id="r.m.id" :m="r.m" :first="r.first" :group="group" :mark="mark(r.m)" :read-by="r.m.id && r.m.user_id === me.id ? readers(r.m).length : 0" :names="names" :on="lit === r.m.id" @menu="menu = $event" @react="react" @jump="jump" @picture="picture = $event" @again="deliver" @forget="forget" @reply="answer" @write="emit('write', $event)" /></template></div></div>
        <button v-if="room && !low" type="button" class="latest" :aria-label="t('Go to the newest', 'Nenda kwenye mpya zaidi')" @click="latest"><Icon name="down" :size="20" /><i v-if="c?.unread" class="num">{{ c.unread }}</i></button>
        <ChatCompose v-if="info && !info.why_not" ref="compose" :info="info" :reply="reply" :edit="edit" @done="reply = edit = null" @sent="low = true; down(true)" /><p v-else-if="info" class="shut"><Icon name="lock" /> {{ info.why_not }}</p>
        <div v-if="over && chat.files && !info?.why_not" class="over">{{ t('Drop the file to send it', 'Achia faili hapa kulituma') }}</div>

        <AppModal v-if="menu" :title="t('Message', 'Ujumbe')" @close="menu = null"><p class="quoted">{{ line(menu) }}</p>
            <div v-if="can.react" class="signs"><button v-for="(r, k) in REACT" :key="k" type="button" :class="{ own: menu.reactions[k]?.includes(me.id), amen: k === 'amen' }" :aria-label="r[1]()" @click="react(menu, k)">{{ r[0] }}</button></div>
            <div class="acts"><button v-if="can.reply" type="button" @click="pick('reply')"><Icon name="reply" />{{ t('Reply', 'Jibu') }}</button><button v-if="group && menu.user_id && menu.user_id !== me.id" type="button" @click="emit('write', menu.user_id); menu = null"><Icon name="chat" />{{ t(`Write to ${menu.name} alone`, `Mwandikie ${menu.name} faraghani`) }}</button><button v-if="can.copy" type="button" @click="pick('copy')"><Icon name="copy" />{{ t('Copy the words', 'Nakili maneno') }}</button><a v-if="can.save" :href="`/api/chat/files/${menu.id}?save=1`" @click="menu = null"><Icon name="download" />{{ t('Download', 'Pakua') }}</a><button v-if="can.edit" type="button" @click="pick('edit')"><Icon name="edit" />{{ t('Edit', 'Hariri') }}</button><button v-if="can.pin" type="button" @click="pick('pin')"><Icon name="pin" />{{ menu.pinned ? t('Take the pin off', 'Ondoa kwenye zilizobandikwa') : t('Pin to the top', 'Bandika juu') }}</button><button v-if="can.report" type="button" @click="pick('report')"><Icon name="flag" />{{ t('Report to the administrators', 'Ripoti kwa wasimamizi') }}</button><button v-if="can.remove" type="button" class="bad" @click="remove"><Icon name="bin" />{{ t('Delete for everyone', 'Futa kwa wote') }}</button></div>
            <p v-if="info.type === 'group' && menu.user_id === me.id && readers(menu).length" class="small mt-3 mb-0"><b>{{ t('Read by', 'Umesomwa na') }}</b> {{ readers(menu).map((p) => p.name).join(', ') }}</p></AppModal>
        <AppModal v-if="reporting" :title="t('Report this message', 'Ripoti ujumbe huu')" @close="reporting = null"><form class="d-grid gap-3" @submit.prevent="sendReport"><p class="quoted mb-0">{{ line(reporting) }}</p><FormField name="reason" :form="report" :label="t('What is wrong?', 'Tatizo ni nini?')" :options="choices('reports')" empty="" required /><FormField name="note" type="textarea" :form="report" :label="t('More about it (optional)', 'Maelezo zaidi (si lazima)')" maxlength="500" /><FormField name="context" type="checkbox" :form="report" :label="t('Also show the administrators the five messages before it', 'Waonyeshe wasimamizi pia ujumbe tano za kabla yake')" /><p class="small mb-0">{{ t('The administrators see this message and your name. The writer does not learn who reported.', 'Wasimamizi wataona ujumbe huu na jina lako. Aliyeandika hataambiwa ni nani ameripoti.') }}</p><p v-if="report.problem" class="text-danger mb-0">{{ report.problem }}</p><button class="btn btn-primary" :disabled="report.sending">{{ t('Send the report', 'Tuma ripoti') }}</button></form></AppModal>
        <AppModal v-if="picture" wide :title="t('Picture', 'Picha')" @close="picture = null"><img :src="picture.src" :alt="picture.m.text ?? ''" class="big"><p v-if="picture.m.text" class="words mt-2">{{ picture.m.text }}</p><a v-if="picture.m.id" class="btn btn-outline-primary mt-2" :href="`/api/chat/files/${picture.m.id}?save=1`">{{ t('Download', 'Pakua') }}</a></AppModal>
    </section>
</template>

<style scoped>
.room { position: relative; display: flex; flex-direction: column; min-width: 0; min-height: 0; height: 100%; } header { display: flex; align-items: center; gap: .15rem; padding: .45rem .3rem; background: var(--k-teal); color: #f4f1e6; }
.name { flex: 1; min-width: 0; display: flex; align-items: center; gap: .6rem; padding: .1rem .3rem; border: 0; background: none; color: inherit; text-align: left; } .name span:last-child { display: grid; min-width: 0; } .name b, .name small { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; } .name small { color: #c9dcd8; line-height: 1.2; min-height: 1.2em; } .name .live { color: var(--k-gold); font-weight: 700; }
.round { flex: none; width: 44px; height: 44px; display: grid; place-items: center; border: 0; border-radius: 50%; background: none; color: inherit; } .round:hover, .round[aria-expanded='true'] { background: #ffffff26; } .round + .name { margin-left: -.35rem; }
.list { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; display: flex; flex-direction: column; padding: .6rem .7rem .8rem; background: var(--c-chat) var(--chat-paper); } .of-day { display: flex; flex-direction: column; } .push { flex: 1; } .note { align-self: center; max-width: 460px; margin: .4rem 0; padding: .45rem .9rem; border-radius: .7rem; background: var(--c-note); color: var(--t-deep); text-align: center; font-size: .9rem; line-height: 1.4; } .day { align-self: center; position: sticky; top: 4px; z-index: 2; margin: .7rem 0 .3rem; } .day span { display: block; padding: .25rem .8rem; border-radius: .6rem; background: var(--c-card); color: var(--t-dim); font-size: .86rem; font-weight: 700; box-shadow: 0 1px 2px #0b1c2226; }
.new { display: flex; align-items: center; gap: .7rem; margin: .8rem 0 .2rem; color: var(--t-act); font-weight: 800; font-size: .9rem; } .new span { padding: .2rem .8rem; border-radius: 99px; background: var(--c-card); } .new::before, .new::after { content: ''; flex: 1; height: 1px; background: var(--k-gold); }
.empty { flex: 1; display: grid; place-content: center; justify-items: center; gap: .6rem; padding: 1.5rem; text-align: center; color: var(--t-dim); background: var(--c-chat) var(--chat-paper); } .shut { margin: 0; padding: .9rem 1rem; background: var(--c-card); border-top: 1px solid var(--c-line); text-align: center; color: var(--t-dim); }
.pinned { display: flex; align-items: center; gap: .6rem; padding: .5rem .9rem; border: 0; border-bottom: 1px solid var(--c-line); background: var(--c-note); color: var(--t-deep); text-align: left; min-height: 42px; } .pinned span:not(.icon) { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.latest { position: absolute; right: 14px; bottom: 82px; width: 46px; height: 46px; display: grid; place-items: center; border-radius: 50%; border: 1px solid var(--c-line); background: var(--c-card); color: var(--t-act); box-shadow: 0 4px 14px #0003; } .latest i { position: absolute; top: -6px; right: -4px; padding: 1px 7px; border-radius: 99px; background: var(--k-gold); color: var(--k-ink); font-style: normal; font-weight: 800; font-size: .8rem; }
.seek { position: relative; padding: .5rem; background: var(--c-card); border-bottom: 1px solid var(--c-line); } .seek ul { list-style: none; margin: .4rem 0 0; padding: 0; max-height: 45vh; overflow-y: auto; } .seek button { display: block; width: 100%; padding: .5rem .6rem; border: 0; border-top: 1px solid var(--c-line); background: none; color: inherit; text-align: left; } .seek span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.over { position: absolute; inset: 8px; display: grid; place-items: center; border: 3px dashed var(--k-gold); border-radius: 1rem; background: #142e36d9; color: #f4f1e6; font-size: 1.3rem; font-weight: 800; pointer-events: none; }
.quoted { padding: .5rem .8rem; border-left: 4px solid var(--k-gold); background: var(--c-soft); border-radius: .4rem; overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; } .signs { display: flex; gap: .5rem; margin-bottom: .8rem; } .signs button { flex: 1; min-height: 52px; border-radius: .7rem; border: 1px solid var(--c-line); background: var(--c-raise); color: var(--t-deep); font-size: 1.5rem; } .signs .amen { font-size: 1.05rem; font-weight: 900; } .signs .own { border: 2px solid var(--t-act); background: var(--c-ok); }
.acts { display: grid; } .acts > * { display: flex; align-items: center; gap: .8rem; min-height: 48px; padding: 0 .5rem; border: 0; border-top: 1px solid var(--c-line); background: none; color: inherit; text-align: left; text-decoration: none; font-weight: 700; } .acts > :hover { background: var(--c-soft); } .acts .bad { color: var(--t-bad); } .big { display: block; max-width: 100%; max-height: 72vh; margin: auto; border-radius: .5rem; }
</style>

import { reactive, watch } from 'vue';
import { me, request, say, serverNow, store } from './store';
import { t } from './i18n';
/**
 * The chat of this person, shared by the menu, the pages and the small messages at the top. News comes over one live connection
 * (realtime/server.js). When it is not there, the app asks for the changes itself, so that nothing is ever missed.
 */
export const chat = reactive({ badge: 0, ready: false, conversations: [], join: [], me: null, all: false, blocked: [], files: null, edit: 15, delete: 60, live: false, connected: false, online: {}, typing: {}, rooms: {}, open: null, here: false, toast: null });

const seconds = () => Math.floor(serverNow() / 1000);
let socket = null; let since = 0; let tries = 0; let started = null; let timer; let beat; let polling = false; let listing = null; let paused = false;
const reading = {};   // the newest message of each conversation that this screen has shown
export const find = (id) => chat.conversations.find((c) => c.id === id);
export const isOn = (id) => !!chat.online[id];
watch(() => store.state?.counts?.chat, (n) => { if (n !== undefined) chat.badge = n; }, { immediate: true });
const count = () => { if (chat.ready) chat.badge = chat.conversations.reduce((n, c) => n + (c.muted ? 0 : c.unread), 0); };
const sort = () => chat.conversations.sort((a, b) => b.at - a.at);

/** The whole list. Calls at the same moment share one answer. */
export function loadList() {
    return listing ??= request('GET', 'chat').then((data) => { 
        // An answer that left the server before a message was read must not bring its number back.
        for (const c of data.conversations) if (c.last && (reading[c.id] ?? 0) >= c.last.id) c.unread = 0;
        Object.assign(chat, data, { ready: true }); count();
    }).finally(() => { listing = null; });
}

// ---------------------------------------------------------------- one conversation
/** Messages in order. A message that is being sent has only a client_id until the server gives it a number. */
export function put(room, m) {
    const at = room.messages.findIndex((x) => (m.id && x.id === m.id) || (m.client_id && x.client_id === m.client_id));
    if (at >= 0) { room.messages[at] = m; } else if (!m.id || !room.newer) {
        const last = room.messages.findLastIndex((x) => x.id && m.id && x.id < m.id);
        const end = !m.id || !room.messages.some((x) => x.id > m.id);
        if (end) { const waiting = m.id ? room.messages.findIndex((x) => !x.id) : -1; waiting >= 0 ? room.messages.splice(waiting, 0, m) : room.messages.push(m); } else if (last >= 0) room.messages.splice(last + 1, 0, m);
    }
    const i = room.info; if (!i) return;
    const pin = i.pinned.findIndex((x) => x.id === m.id);
    if (m.pinned && !m.deleted) { pin >= 0 ? (i.pinned[pin] = m) : i.pinned.unshift(m); } else if (pin >= 0) i.pinned.splice(pin, 1);
}
export async function openRoom(id, around = null) {
    const data = await request('GET', `chat/${id}${around ? `?around=${around}` : ''}`);
    const waiting = chat.rooms[id]?.messages.filter((m) => !m.id) ?? [];
    chat.rooms[id] = { info: data.conversation, messages: [...data.messages, ...(data.newer ? [] : waiting)], older: data.older, newer: data.newer, busy: false };
    const ids = Object.keys(chat.rooms); if (ids.length > 12) delete chat.rooms[ids.find((k) => Number(k) !== id && Number(k) !== chat.open)];
    return chat.rooms[id];
}
export async function refreshInfo(id) { const room = chat.rooms[id]; if (!room) return; try { room.info = (await request('GET', `chat/${id}?after=999999999999`)).conversation; } catch (e) { if (e.status === 404) delete chat.rooms[id]; } }
export async function more(room, id, way) {
    if (room.busy) return; room.busy = true;
    try {
        const real = room.messages.filter((m) => m.id); const edge = way === 'before' ? real[0]?.id : real.at(-1)?.id;
        if (!edge) return;
        const data = await request('GET', `chat/${id}/messages?${way}=${edge}`);
        const have = new Set(real.map((m) => m.id)); const rows = data.messages.filter((m) => !have.has(m.id));
        if (way === 'before') { room.messages.unshift(...rows); room.older = data.older; } else { room.messages.push(...rows); room.newer = data.newer; }
    } finally { room.busy = false; }
}
/** Everything up to the newest is read. */
export function read(id) {
    const room = chat.rooms[id]; const c = find(id); const last = room?.messages.findLast((m) => m.id)?.id;
    if (!last || room.newer || document.hidden || (reading[id] ?? 0) >= last || !(c?.unread > 0 || room.fresh)) return;
    reading[id] = last; room.fresh = false; if (c) c.unread = 0; count();
    request('POST', `chat/${id}/read`, { up_to: last }).then((r) => { const now = find(id); if (now && (now.last?.id ?? 0) <= last) now.unread = 0; chat.badge = r.badge; }).catch(() => { reading[id] = 0; });
}


// ---------------------------------------------------------------- what comes in
const short = (m) => ({ id: m.id, user_id: m.user_id, name: m.name?.replace(/^(Eng|Dr|Rev|Mr|Mrs|Ms|Pr)\.?\s+/i, '').split(' ')[0], type: m.type, deleted: m.deleted, text: m.text?.slice(0, 120), data: m.type === 'system' ? m.data : null, at: m.at });
let gotTimer;
function message(m) {
    const c = find(m.c); const mine = m.user_id === me.value?.id; const room = chat.rooms[m.c];
    if (chat.typing[m.c]) delete chat.typing[m.c][m.user_id];   // they are done writing
    if (!c) { loadList().catch(() => {}); if (room) put(room, m); if (!mine && m.type !== 'system') pop(m, null); return; }
    const isNew = m.id > (c.last?.id ?? 0);
    if (isNew || c.last?.id === m.id) { c.last = short(m); if (isNew) c.at = m.at; }
    if (room) { put(room, m); if (isNew && !mine) room.fresh = true; }
    if (isNew) {
        sort();
        if (!mine && m.type !== 'system' && !m.deleted) {
            c.unread += 1; count();
            if (c.type === 'direct') { clearTimeout(gotTimer); gotTimer = setTimeout(() => request('POST', 'chat/received').catch(() => {}), 700); }
            if ((chat.open !== m.c || document.hidden) && (!c.muted || m.announcement || m.mentions?.includes(me.value.id))) pop(m, c);
        }
    }
}
let popTimer;
function pop(m, c) { if (chat.here && !chat.open && !document.hidden) return; chat.toast = { id: m.c, name: !c || c.type === 'direct' ? m.name : `${m.name ?? ''} · ${c.type === 'announcement' ? 'KDTC' : c.name}`, text: line(m) }; clearTimeout(popTimer); popTimer = setTimeout(() => { chat.toast = null; }, 6000); }
/** Each person keeps one of six colours, for the circle and the name in a group. */
export const tone = (name) => [...(name ?? '')].reduce((s, x) => (s * 31 + x.codePointAt(0)) % 9973, 7) % 6;
/** One line about a message. */
export const line = (m) => !m ? '' : m.type === 'system' ? t(m.data?.en, m.data?.sw) : m.deleted ? t('Message deleted', 'Ujumbe umefutwa') : m.text || { image: t('Picture', 'Picha'), voice: t('Voice note', 'Ujumbe wa sauti'), file: t('Document', 'Hati') }[m.type] || '';

const marks = (r) => {
    const c = find(r.c); const info = chat.rooms[r.c]?.info; const up = (o, k, n) => { if (o && n > (o[k] ?? 0)) o[k] = n; };
    if (r.user_id === me.value?.id) { if (c && r.read >= (c.last?.id ?? 0) && c.unread) { c.unread = 0; count(); } return; }
    for (const o of c?.type === 'direct' ? [c, info] : [info?.members?.find((x) => x.id === r.user_id)]) { up(o, 'read', r.read); up(o, 'delivered', Math.max(r.delivered ?? 0, r.read ?? 0)); }
};
const EVENTS = {
    message, read: marks, delivered: marks,
    hello: (d) => { chat.online = Object.fromEntries(d.online.map((id) => [id, true])); },
    presence: (d) => { if (d.on) { chat.online[d.user_id] = true; return; } delete chat.online[d.user_id]; for (const p of [...chat.conversations.map((c) => c.person), ...Object.values(chat.rooms).flatMap((r) => [r.info?.person, ...(r.info?.members ?? [])])]) if (p?.id === d.user_id) p.seen = d.at; },
    typing: (d) => { const room = chat.typing[d.c] ??= {}; clearTimeout(room[d.user_id]?.timer); room[d.user_id] = { name: d.name, timer: setTimeout(() => { delete chat.typing[d.c]?.[d.user_id]; }, 4500) }; },
    conversation: (d) => { loadList().catch(() => {}); refreshInfo(d.id); },
};
const writers = (id) => Object.values(chat.typing[id] ?? {}).map((x) => x.name);
export const typingWords = (id, alone) => { const w = writers(id); return !w.length ? '' : alone ? t('is writing…', 'anaandika…') : w.length === 1 ? t(`${w[0]} is writing…`, `${w[0]} anaandika…`) : t(`${w.length} people are writing…`, `Watu ${w.length} wanaandika…`); };

/** Whatever happened while the connection was away. */
async function catchUp() {
    if (polling || !me.value) return; polling = true;
    try {
        const data = await request('GET', `chat/changes?since=${since || seconds()}`);
        if (data.full) { chat.rooms = Object.fromEntries(Object.entries(chat.rooms).filter(([k]) => Number(k) === chat.open)); await loadList(); if (chat.open) await openRoom(chat.open); } else { if (data.moved) await loadList(); data.messages.forEach(message); data.reads.forEach(marks); }
        since = data.now;
    } catch { /* the next turn tries again */ } finally { polling = false; }
}

// ---------------------------------------------------------------- the connection
const alive = () => socket?.readyState === 1;
function connect() {
    clearTimeout(timer);
    if (!started || !chat.live || paused || (socket && socket.readyState < 2)) return;
    const s = socket = new WebSocket(`${location.protocol === 'https:' ? 'wss' : 'ws'}://${location.host}/ws`);
    let was = 0;
    s.onopen = () => { was = Date.now(); chat.connected = true; if (since) catchUp(); else since = seconds(); };
    s.onmessage = (e) => { clearTimeout(beat); beat = null; since = seconds() - 2; const m = JSON.parse(e.data); EVENTS[m.event]?.(m.data); };
    s.onclose = (e) => {
        if (socket !== s) return; socket = null; chat.connected = false; chat.online = {}; clearTimeout(beat); beat = null;
        if (e.code === 4001) { paused = true; return; }   // too many windows; this one asks for news instead
        tries = Date.now() - was > 60000 ? 0 : tries + 1;
        timer = setTimeout(connect, e.code === 4000 ? 300 : Math.min(1000 * 2 ** tries, 30000) * (0.7 + Math.random() * 0.6));
    };
}
const check = () => { if (alive() && !beat) { socket.send('{"ping":1}'); beat = setTimeout(() => socket?.close(), 8000); } };
let turn = 0;
setInterval(() => {
    if (!started || document.hidden) return; turn += 1;
    if (alive()) { if (turn % 6 === 0) check(); } else if (turn % (chat.here ? 1 : 8) === 0) catchUp();
}, 4000);
document.addEventListener('visibilitychange', () => { if (document.hidden || !started) return; paused = false; if (alive()) check(); else { tries = 0; catchUp(); connect(); } });
window.addEventListener('online', () => { tries = 0; connect(); });

/** Begins when an active member is logged in, and ends when they leave. */
export async function start() {
    if (started === me.value.id) return; stop(); started = me.value.id; since = seconds(); chat.badge = store.state.counts?.chat ?? 0;
    try { await loadList(); } catch { /* the page of the chat asks again */ }
    connect();
}
export function stop() {
    started = null; clearTimeout(timer); const s = socket; socket = null; s?.close();
    Object.assign(chat, { badge: 0, ready: false, conversations: [], join: [], connected: false, online: {}, typing: {}, rooms: {}, open: null, toast: null });
    for (const k of Object.keys(reading)) delete reading[k];
}
let told = 0;
export const writing = (id) => { if (alive() && Date.now() - told > 2000) { told = Date.now(); socket.send(JSON.stringify({ typing: id })); } };

// ---------------------------------------------------------------- sending
const uid = () => `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
/** Shown at once; the clock beside it becomes a tick when the server has it. 'file' = { blob, name, kind, seconds, width, height }. */
export async function send(id, { text = '', reply = null, mentions = [], announcement = false, file = null }) {
    const room = chat.rooms[id];
    const m = { client_id: uid(), c: id, user_id: me.value.id, name: me.value.name, type: file?.kind ?? 'text', text: text || null, mentions, announcement, reply: reply && { id: reply.id, name: reply.name, type: reply.type, text: reply.text?.slice(0, 140) }, reactions: {}, at: seconds(), state: 'sending',
        file: file && { name: file.name, size: file.blob.size }, data: file && { seconds: file.seconds, width: file.width, height: file.height }, local: file && file.kind !== 'file' ? URL.createObjectURL(file.blob) : null, job: { file, sent: 0 } };
    put(room, m); await deliver(room.messages.find((x) => x.client_id === m.client_id));
}
export async function deliver(m) {
    m.state = 'sending'; m.problem = ''; const f = m.job.file;
    try {
        let ticket = null;
        if (f) {
            const to = await again(() => request('POST', `chat/${m.c}/upload`, { kind: f.kind, name: f.name, size: f.blob.size }));
            await new Promise((ok, bad) => {
                const x = new XMLHttpRequest(); x.open('PUT', to.url); x.setRequestHeader('Content-Type', to.type); x.timeout = 600000;
                x.upload.onprogress = (e) => { m.job.sent = Math.round((e.loaded / e.total) * 100); };
                x.onload = () => (x.status < 300 ? ok() : bad(new Error())); x.onerror = x.ontimeout = () => bad(new Error(t('The upload stopped. Check your internet and try again.', 'Upakiaji umekatika. Kagua intaneti kisha jaribu tena.'))); x.send(f.blob);
            });
            ticket = to.ticket;
        }
        const r = await again(() => request('POST', `chat/${m.c}/messages`, { text: m.text, ticket, client_id: m.client_id, reply_to: m.reply?.id ?? null, mentions: m.mentions, announcement: m.announcement, ...(f ? { seconds: f.seconds, width: f.width, height: f.height } : {}) }));
        const local = m.local; message(r.sent); const c = find(m.c); if (!c) loadList();
        if (local) setTimeout(() => URL.revokeObjectURL(local), 60000);
    } catch (e) { m.state = 'failed'; m.problem = Object.values(e.errors ?? {})[0]?.[0] ?? e.message; }
}
/** The page was open for long: a new token, then once more. */
async function again(call) { try { return await call(); } catch (e) { if (e.status !== 419) throw e; await request('GET', 'state'); return call(); } }
/** A change that answers with a few words, or with a problem. */
export async function change(method, url, body) { const r = await again(() => request(method, `chat/${url}`, body)); if (r.message) say(r.message); return r; }
export const forget = (m) => { const room = chat.rooms[m.c]; const at = room?.messages.indexOf(m); if (at >= 0) room.messages.splice(at, 1); };

/** "online", or when they were last here. */
export function seenWords(p) {
    if (!p) return ''; if (isOn(p.id)) return t('online', 'yupo mtandaoni'); if (!p.seen) return '';
    const min = Math.max(1, Math.round((seconds() - p.seen) / 60));
    if (min < 60) return t(`last seen ${min} min ago`, `alionekana dakika ${min} zilizopita`); const h = Math.round(min / 60);
    if (h < 24) return t(`last seen ${h} h ago`, `alionekana saa ${h} zilizopita`); const d = Math.round(h / 24);
    return d < 60 ? t(`last seen ${d} days ago`, `alionekana siku ${d} zilizopita`) : '';
}

/** A message on a phone wakes it only when its owner asked for it here. */
export async function phoneAlerts(on) {
    const reg = await navigator.serviceWorker.ready; const old = await reg.pushManager.getSubscription();
    if (!on) { if (old) { await change('DELETE', 'push', { endpoint: old.endpoint }); await old.unsubscribe(); } return false; }
    if (await Notification.requestPermission() !== 'granted') throw new Error(t('Your phone does not allow notices from KDTC. Allow them in the settings of the browser.', 'Simu yako hairuhusu taarifa kutoka KDTC. Ziruhusu kwenye mipangilio ya kivinjari.'));
    const { key } = await request('GET', 'chat/push'); const bytes = Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
    let sub = old; if (sub && String(new Uint8Array(sub.options.applicationServerKey ?? [])) !== String(bytes)) { await sub.unsubscribe(); sub = null; }
    sub ??= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes });
    await change('POST', 'push', { endpoint: sub.endpoint }); return true;
}
export const canAlert = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
export const hasAlerts = async () => canAlert() && Notification.permission === 'granted' && !!(await (await navigator.serviceWorker.ready).pushManager.getSubscription());

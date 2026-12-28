/**
 * Stands in front of Laravel in the same container. Pages and data go on to Apache unchanged; /ws keeps the open screens of the chat connected.
 * A connection costs almost nothing here, while in Apache each one would hold a whole process.
 *
 * It decides nothing: who someone is, and whom "is writing…" goes to, it asks Laravel with the visitor's own cookie. What to say, and to whom,
 * comes from Laravel (App\Services\Realtime) on a second port that only this machine can reach.
 */
import http from 'node:http';
import { timingSafeEqual } from 'node:crypto';
import { WebSocketServer } from 'ws';

const { PORT = 10000, APP_PORT = 8081, REALTIME_PORT = 8090, REALTIME_KEY = '' } = process.env;
// A new connection for each request: Laravel still works on emails after an answer, and the next request must not wait for that.
const agent = new http.Agent({ keepAlive: false, maxSockets: 40 });
const people = new Map();   // user id → its connections
const EACH = 8;             // connections one person may have at a time

const say = (ws, event, data) => { if (ws.readyState === 1 && ws.bufferedAmount < 1e6) ws.send(JSON.stringify({ event, data })); };
const shown = (id) => !!people.get(id)?.size;
const all = (event, data) => { for (const set of people.values()) for (const ws of set) say(ws, event, data); };

/** Asks Laravel something as this visitor. */
const ask = (path, headers) => new Promise((resolve) => {
    const r = http.get({ port: APP_PORT, host: '127.0.0.1', path, agent, timeout: 10000, headers: { ...headers, accept: 'application/json' } }, (res) => {
        let text = ''; res.setEncoding('utf8'); res.on('data', (d) => { text += d; });
        res.on('end', () => { try { resolve(res.statusCode === 200 ? JSON.parse(text) : null); } catch { resolve(null); } });
    });
    r.on('timeout', () => r.destroy()); r.on('error', () => resolve(null));
});
const pass = (h) => Object.fromEntries(['host', 'cookie', 'x-forwarded-for', 'x-forwarded-proto', 'x-forwarded-host', 'x-forwarded-port', 'user-agent'].filter((k) => h[k]).map((k) => [k, h[k]]));

/**
 * The address of the visitor. The hosting platform puts machines of its own in between, so the last address is never the visitor's.
 * Cloudflare, which is in front of Render, writes it down; a visitor cannot set that header. Laravel gets this one address only.
 */
let told = false;
const visitor = (req) => {
    const from = req.headers['cf-connecting-ip'] ? 'cf-connecting-ip' : req.headers['x-forwarded-for'] ? 'x-forwarded-for' : 'the connection';
    if (!told && from !== 'the connection') { told = true; console.log(`Visitors are known by ${from}`); }
    return String(req.headers[from] ?? req.socket.remoteAddress).split(',')[0].trim();
};

// ---------------------------------------------------------------- pages and data
const web = http.createServer((req, res) => {
    const to = http.request({ port: APP_PORT, host: '127.0.0.1', method: req.method, path: req.url, headers: { ...req.headers, 'x-forwarded-for': visitor(req) }, agent }, (answer) => {
        const headers = { ...answer.headers }; delete headers.connection; delete headers['keep-alive'];
        res.writeHead(answer.statusCode, answer.statusMessage, headers); answer.pipe(res); answer.on('error', () => res.destroy());
    });
    to.on('error', () => { if (res.headersSent) return res.destroy(); res.writeHead(502, { 'Content-Type': 'text/plain; charset=utf-8', 'Retry-After': '5' }); res.end('KDTC is starting. Try again in a moment.'); });
    res.on('close', () => { if (!res.writableFinished) to.destroy(); });
    req.pipe(to);
});
web.keepAliveTimeout = 65000; web.headersTimeout = 70000; web.requestTimeout = 300000;

// ---------------------------------------------------------------- the live connections
const sockets = new WebSocketServer({ noServer: true, maxPayload: 2048 });
const no = (socket, code) => { socket.end(`HTTP/1.1 ${code}\r\nConnection: close\r\nContent-Length: 0\r\n\r\n`); };
web.on('upgrade', async (req, socket, head) => {
    socket.on('error', () => socket.destroy());
    if (req.url !== '/ws') return no(socket, '404 Not Found');
    // Another website may not connect with a visitor's cookie.
    let from = ''; try { from = new URL(req.headers.origin).host; } catch { /* none */ }
    if (from !== (req.headers['x-forwarded-host'] ?? req.headers.host) && from !== req.headers.host) return no(socket, '403 Forbidden');
    const headers = { ...pass(req.headers), 'x-forwarded-for': visitor(req) }; const who = await ask('/api/chat/session', headers);
    if (!who?.id) return no(socket, '401 Unauthorized');
    if (!socket.destroyed) sockets.handleUpgrade(req, socket, head, (ws) => open(ws, who, headers));
});

function open(ws, who, headers) {
    const id = who.id; const was = shown(id);
    Object.assign(ws, { id, alive: true, rooms: new Map(), since: Date.now(), sent: 0 });
    if (!people.has(id)) people.set(id, new Set());
    const mine = people.get(id); mine.add(ws);
    if (mine.size > EACH) [...mine][0].close(4001, 'too many');
    say(ws, 'hello', { online: [...people.keys()].filter(shown) });
    if (!was) all('presence', { user_id: id, on: true });
    ws.on('pong', () => { ws.alive = true; });
    ws.on('error', () => ws.terminate());
    ws.on('message', async (raw) => {
        ws.alive = true;
        let m; try { m = JSON.parse(raw); } catch { return; }
        if (m?.ping) return say(ws, 'pong', {});
        const c = m?.typing;
        if (!Number.isInteger(c) || Date.now() - ws.sent < 1500) return;
        ws.sent = Date.now();
        let room = ws.rooms.get(c);
        if (!room || Date.now() - room.at > 60000) {
            const found = await ask(`/api/chat/${c}/audience`, headers);
            room = { at: Date.now(), people: found?.people ?? [], name: found?.name };
            if (ws.rooms.size > 200) ws.rooms.clear();
            ws.rooms.set(c, room);
        }
        for (const p of room.people) for (const other of people.get(p) ?? []) say(other, 'typing', { c, user_id: id, name: room.name });
    });
    ws.on('close', () => {
        mine.delete(ws); if (!mine.size && people.get(id) === mine) people.delete(id);
        // Someone who only opened another page is back within seconds.
        if (!shown(id)) setTimeout(() => {
            if (shown(id)) return;
            all('presence', { user_id: id, on: false, at: Math.floor(Date.now() / 1000) }); left(id);
        }, 4000);
    });
}
const left = (id) => {
    const body = JSON.stringify({ id });
    const r = http.request({ port: APP_PORT, host: '127.0.0.1', path: '/api/realtime/left', method: 'POST', agent, headers: { 'X-Key': REALTIME_KEY, 'Content-Type': 'application/json', accept: 'application/json', 'Content-Length': Buffer.byteLength(body) } }, (res) => res.resume());
    r.on('error', () => {}); r.end(body);
};
// A phone that went away says nothing, so ask. After half an hour everyone is asked again who they are: the phone comes back by itself.
setInterval(() => { for (const set of people.values()) for (const ws of set) { if (!ws.alive) { ws.terminate(); continue; } if (Date.now() - ws.since > 1800000) { ws.close(4000, 'again'); continue; } ws.alive = false; ws.ping(); } }, 25000);

// ---------------------------------------------------------------- what Laravel says
const same = (k) => { const a = Buffer.from(String(k ?? '')); const b = Buffer.from(REALTIME_KEY); return b.length > 0 && a.length === b.length && timingSafeEqual(a, b); };
const inside = http.createServer((req, res) => {
    let text = ''; req.setEncoding('utf8'); req.on('data', (d) => { text += d; if (text.length > 5e6) req.destroy(); });
    req.on('end', () => {
        if (req.method !== 'POST' || !same(req.headers['x-key'])) { res.writeHead(404); return res.end(); }
        try {
            const m = JSON.parse(text);
            if (req.url === '/publish') { if (m.to === '*') all(m.event, m.data); else for (const id of m.to) for (const ws of people.get(id) ?? []) say(ws, m.event, m.data); }
            if (req.url === '/drop') for (const ws of people.get(m.id) ?? []) ws.close(4000, 'again');
            res.writeHead(204); res.end();
        } catch { res.writeHead(400); res.end(); }
    });
});

process.on('uncaughtException', (e) => { console.error('realtime:', e.message); if (e.code === 'EADDRINUSE') process.exit(1); });
inside.listen(REALTIME_PORT, '127.0.0.1');
web.listen(PORT, '0.0.0.0', () => console.log(`KDTC listens on ${PORT}, Laravel on ${APP_PORT}`));

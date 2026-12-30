// Makes KDTC installable. Only the design files and the books of the Bible that were opened are stored on the phone, never member data.
const CACHE = 'kdtc-files-1';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
    const url = new URL(e.request.url);
    if (e.request.method !== 'GET' || url.origin !== location.origin) return;
    if (/^\/(build\/assets|icons|bible)\//.test(url.pathname) || url.pathname === '/logo.png') {
        e.respondWith(caches.open(CACHE).then(async (cache) => {
            const saved = await cache.match(e.request);
            if (saved) return saved;
            const fresh = await fetch(e.request);
            if (fresh.ok) cache.put(e.request, fresh.clone());
            return fresh;
        }));
    } else if (e.request.mode === 'navigate') {
        e.respondWith(fetch(e.request).catch(() => new Response(
            '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>KDTC</title><body style="font:18px sans-serif;background:#1C3D47;color:#F4F1E6;padding:20vh 24px;text-align:center"><h1>KDTC</h1><p>Hakuna intaneti. Unganisha kisha ufungue tena.<br>You are offline. Connect and open again.</p>',
            { headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
    }
});

// News while KDTC is closed. The push is empty; the phone asks KDTC what is new. It shows who wrote, or what kind of notice came, never the words.
// What was shown last is remembered, so that a message does not ring for an old notice again.
const STATE = '/kdtc-shown';
const shown = async () => (await (await caches.open(CACHE)).match(STATE))?.json().catch(() => ({})) ?? {};
const remember = async (x) => (await caches.open(CACHE)).put(STATE, new Response(JSON.stringify(x)));
const ring = (title, body, tag, url) => self.registration.showNotification(title, { body, icon: '/icons/icon-192.png', badge: '/icons/icon-192.png', tag, renotify: true, data: { url } });
self.addEventListener('push', (e) => e.waitUntil((async () => {
    const open = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    if (open.some((c) => c.visibilityState === 'visible')) return;
    const news = await fetch('/api/chat/waiting', { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
    if (!news) { await ring('KDTC', 'Una taarifa mpya · You have news', 'kdtc-news', '/app'); return; }
    const last = await shown(); const chat = news.n && news.m > (last.m ?? 0); const notice = news.notice && news.notice.id > (last.notice ?? 0);
    await remember({ m: Math.max(last.m ?? 0, news.m ?? 0), notice: Math.max(last.notice ?? 0, news.notice?.id ?? 0) });
    if (chat) await ring(news.from ?? 'KDTC', news.n > 1 ? `Ujumbe ${news.n} mpya · ${news.n} new messages` : 'Ujumbe mpya · New message', 'kdtc-chat', news.c ? `/app/chat/${news.c}` : '/app/chat');
    if (notice) await ring('KDTC', news.notice.n > 1 ? `${news.notice.sw} · Taarifa ${news.notice.n} mpya` : `${news.notice.sw} · ${news.notice.en}`, 'kdtc-notice', '/app/notices');
})()));
self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    e.waitUntil((async () => {
        const open = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        if (open[0]) { await open[0].focus(); open[0].postMessage({ go: e.notification.data.url }); } else await self.clients.openWindow(e.notification.data.url);
    })());
});

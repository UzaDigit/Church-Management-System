// Makes KDTC installable. Only the design files are stored on the phone, never member data.
const CACHE = 'kdtc-files-1';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
    const url = new URL(e.request.url);
    if (e.request.method !== 'GET' || url.origin !== location.origin) return;
    if (/^\/(build\/assets|icons)\//.test(url.pathname) || url.pathname === '/logo.png') {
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

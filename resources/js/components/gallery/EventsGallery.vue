<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { act, ask, me, request, say, store, useForm, usePage } from '../../store';
import { clock, date, t, tr } from '../../i18n';
import { copies } from '../../pictures';
import Icon from '../Icon.vue';
import AlbumCard from './AlbumCard.vue';
import AlbumForm from './AlbumForm.vue';
import PhotoViewer from './PhotoViewer.vue';
/** Events and gallery: what is coming, and what was done, in pictures. The same page on the website and in the app; the server decides what each person sees. */
const route = useRoute(); const router = useRouter();
const inside = computed(() => route.name === 'gallery');
const link = (id) => ({ name: route.name, params: { id } });
const id = computed(() => Number(route.params.id) || null);
const page = usePage('public/gallery', { albums: [], waiting: [] });
const coming = usePage('public/programmes', { weekly: [], special: [] });
const next = computed(() => coming.data.special.slice(0, 4));
const year = ref(null); const years = computed(() => [...new Set(page.data.albums.map((a) => a.held_on.slice(0, 4)))]);
const shown = computed(() => page.data.albums.filter((a) => !year.value || a.held_on.startsWith(year.value)));
const [first, rest] = [computed(() => shown.value[0]), computed(() => shown.value.slice(1))];
// ---- new album
const making = ref(null);   // {} or { event }
const all = ref(false); const waiting = computed(() => [...page.data.waiting].sort((a, b) => a.weekly - b.weekly).slice(0, all.value ? 20 : 4));
watch(() => page.ready, () => { const e = route.query.event && page.data.waiting.find((x) => x.id === Number(route.query.event)); if (e) making.value = { event: e }; });
const made = (n) => { making.value = null; page.reload(); router.push(link(n)); };

// ---- one album
const album = usePage(() => (id.value ? `public/gallery/${id.value}` : null), null);
watch(id, (n) => { album.data = null; album.problem = ''; if (n) album.reload(); else page.reload(); });
const a = computed(() => album.data); const viewing = ref(null); const editing = ref(false);
const reload = () => album.reload();
const share = () => { const url = `${location.origin}/gallery/${a.value.id}`; const text = `${tr(a.value, 'title')}, KDTC: ${url}`; return `https://wa.me/?text=${encodeURIComponent(text)}`; };
const SHOWN = computed(() => [{ value: 'draft', label: t('Nobody yet: I am still preparing it', 'Bado hakuna: ninaiandaa') }, { value: 'members', label: t('Members of KDTC', 'Wanachama wa KDTC') }, ...(a.value?.can_publish ? [{ value: 'public', label: t('Everyone, on the website too', 'Kila mtu, hata kwenye tovuti') }] : [])]);
const showing = ref(false); const to = useForm({ shown_to: 'members', agreed: false });
const startShow = () => { to.reset({ shown_to: a.value.shown_to === 'draft' ? 'members' : a.value.shown_to, agreed: a.value.shown_to === 'public' }); showing.value = true; };
const saveShow = async () => { if (await to.send('PUT', `gallery/${a.value.id}/shown`)) { showing.value = false; reload(); } };
const remove = async () => { if (await ask(t(`Delete the album "${tr(a.value, 'title')}" with its ${a.value.count} pictures? They cannot be put back.`, `Ufute albamu "${tr(a.value, 'title')}" na picha zake ${a.value.count}? Haziwezi kurudishwa.`)) && await act('DELETE', `gallery/${a.value.id}`)) router.replace(link(undefined)); };

// ---- adding pictures: each is made smaller on the phone, then goes straight to the storage. Three at a time.
const job = ref(null);   // { total, done, failed: [] }
const put = async (url, blob) => { const r = await fetch(url, { method: 'PUT', headers: { 'Content-Type': 'image/jpeg' }, body: blob }); if (!r.ok) throw new Error(); };
const twice = async (go) => { try { return await go(); } catch (e) { if (e.status >= 400 && e.status < 500) throw e; await new Promise((ok) => setTimeout(ok, 1500)); return go(); } };
const one = async (n, file) => {
    const [large, small] = await copies(file);
    const at = await twice(() => request('POST', `gallery/${n}/upload`, { size: large.blob.size, small: small.blob.size, width: large.width, height: large.height }));
    await Promise.all([twice(() => put(at.large, large.blob)), twice(() => put(at.small, small.blob))]);
    const { photo } = await twice(() => request('POST', `gallery/${n}/photos`, { ticket: at.ticket }));
    if (a.value?.id === n && !a.value.photos.some((p) => p.id === photo.id)) { a.value.photos.push(photo); a.value.count = a.value.photos.length; }
};
const add = async (files) => {
    files = [...files].filter((f) => f.type.startsWith('image/')); if (!files.length || job.value) return;
    const n = a.value.id; const room = a.value.most - a.value.photos.length; if (files.length > room) { say(t(`This album has room for ${room} more pictures.`, `Albamu hii ina nafasi ya picha ${room} tu.`)); files = files.slice(0, room); if (!files.length) return; }
    job.value = { total: files.length, done: 0, failed: [], why: '' }; const queue = [...files];
    await Promise.all([1, 2, 3].map(async () => { while (queue.length) { const f = queue.shift(); try { await one(n, f); } catch (e) { job.value.failed.push(f); job.value.why = e.status ? e.message : ''; } job.value.done++; } }));
    const { failed, why } = job.value; job.value = failed.length ? { failed, why, total: 0, done: 0 } : null;
    if (a.value?.id === n) reload();
};
const again = () => { const f = job.value.failed; job.value = null; add(f); };
const chosen = (e) => { const f = [...e.target.files]; e.target.value = ''; add(f); };
const over = ref(false); const drop = (e) => { over.value = false; if (a.value.can_manage) add(e.dataTransfer.files); };
</script>

<template>
    <div v-if="id" class="d-grid gap-3">
        <div><RouterLink class="back" :to="link(undefined)">‹ {{ t('All events and pictures', 'Matukio na picha zote') }}</RouterLink></div>
        <p v-if="album.problem" class="mb-0">{{ t('This album is not here, or it is for members who have logged in.', 'Albamu hii haipo, au ni ya wanachama walioingia.') }} <RouterLink v-if="!me" to="/login">{{ t('Log in', 'Ingia') }}</RouterLink></p>
        <template v-if="a">
            <header><h1 class="mb-1">{{ tr(a, 'title') }}</h1><p class="when">{{ date(a.held_on) }} · {{ a.count }} {{ t(a.count === 1 ? 'picture' : 'pictures', 'picha') }}</p><p v-if="tr(a, 'about')" class="about">{{ tr(a, 'about') }}</p>
                <div class="d-flex flex-wrap gap-2"><a v-if="a.shown_to === 'public'" class="btn btn-outline-primary" :href="share()" target="_blank" rel="noopener"><Icon name="whatsapp" /> {{ t('Share', 'Shirikisha') }}</a></div></header>
            <section v-if="a.can_manage" class="tools" :class="{ over }" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="drop">
                <div class="d-flex flex-wrap gap-2"><label class="btn" :class="[a.count ? 'btn-outline-primary' : 'btn-primary', { disabled: job?.total }]"><Icon name="image" /> {{ t('Add pictures', 'Weka picha') }}<input type="file" accept="image/*" multiple class="visually-hidden" :disabled="!!job?.total" @change="chosen"></label><button v-if="a.count" type="button" class="btn" :class="a.shown_to === 'draft' ? 'btn-primary' : 'btn-outline-primary'" @click="startShow">{{ a.shown_to === 'draft' ? t('Show the album', 'Onyesha albamu') : t('Who sees it', 'Wanaoiona') }}</button><button type="button" class="btn btn-outline-primary" @click="editing = true">{{ t('Change the words', 'Badili maneno') }}</button><button type="button" class="btn btn-outline-danger" @click="remove">{{ t('Delete', 'Futa') }}</button></div>
                <p class="mb-0">{{ { draft: t('Only those who prepare the pictures see this album now.', 'Kwa sasa albamu hii inaonwa na wanaoandaa picha tu.'), members: t('Members see this album. It is not on the website.', 'Wanachama wanaiona albamu hii. Haipo kwenye tovuti.'), public: t('Everyone sees this album, on the website too.', 'Kila mtu anaiona albamu hii, hata kwenye tovuti.') }[a.shown_to] }} <span v-if="!a.count" class="d-none d-md-inline">{{ t('You can also drop pictures here.', 'Unaweza pia kudondosha picha hapa.') }}</span></p>
                <div v-if="job?.total" role="status"><b>{{ t(`Sending ${Math.min(job.done + 1, job.total)} of ${job.total}. Keep this page open.`, `Inatuma ${Math.min(job.done + 1, job.total)} kati ya ${job.total}. Usifunge ukurasa huu.`) }}</b><div class="progress mt-1"><div class="progress-bar" :style="{ width: (job.done / job.total) * 100 + '%' }"></div></div></div>
                <div v-else-if="job" class="bad" role="alert">{{ t(`${job.failed.length} pictures were not sent. `, `Picha ${job.failed.length} hazikutumwa. `) + job.why }} <button type="button" class="btn btn-sm btn-primary" @click="again">{{ t('Try again', 'Jaribu tena') }}</button> <button type="button" class="btn btn-sm btn-outline-primary" @click="job = null">{{ t('Leave them', 'Ziache') }}</button></div></section>
            <div class="photos"><button v-for="(p, i) in a.photos" :key="p.id" type="button" :style="{ '--r': p.width / p.height }" :aria-label="tr(p, 'caption') || t(`Open picture ${i + 1}`, `Fungua picha ya ${i + 1}`)" @click="viewing = i"><img :src="p.small" alt="" loading="lazy" draggable="false" @contextmenu.prevent></button></div>
        </template>
        <PhotoViewer v-if="viewing !== null && a" :photos="a.photos" :start="viewing" :manage="a.can_manage" :cover="a.cover_id" @close="viewing = null" @changed="reload" />
        <AlbumForm v-if="editing" :album="a" @close="editing = false" @saved="editing = false; reload()" />
        <AppModal v-if="showing" :title="t('Who may see the album?', 'Nani aone albamu?')" @close="showing = false"><form class="d-grid gap-3" @submit.prevent="saveShow"><div class="d-grid gap-2"><label v-for="o in SHOWN" :key="o.value" class="pick" :class="{ on: to.data.shown_to === o.value }"><input v-model="to.data.shown_to" type="radio" name="shown" :value="o.value" class="form-check-input"> {{ o.label }}</label></div>
            <p v-if="!a.can_publish" class="small text-secondary mb-0">{{ t('An administrator puts pictures on the website.', 'Msimamizi mkuu ndiye anayeweka picha kwenye tovuti.') }}</p>
            <FormField v-if="to.data.shown_to === 'public' && a.shown_to !== 'public'" name="agreed" type="checkbox" :form="to" :label="t('The people in these pictures agree to be on the website. For children, a parent or guardian agreed.', 'Waliomo kwenye picha hizi wamekubali ziwe kwenye tovuti. Kwa watoto, mzazi au mlezi amekubali.')" />
            <p v-if="to.problem" class="text-danger mb-0">{{ to.problem }}</p><button class="btn btn-primary" :disabled="to.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>

    <div v-else class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h1 class="mb-0">{{ t('Events and gallery', 'Matukio na picha') }}</h1><button v-if="inside && page.data.can_add" type="button" class="btn btn-primary" :disabled="!page.data.ready" @click="making = {}">{{ t('New album', 'Albamu mpya') }}</button></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <section v-if="inside && page.data.waiting.length" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Held, and still without pictures', 'Yamefanyika, bado hayana picha') }}</h2><div v-for="e in waiting" :key="e.id" class="list-row"><div><b>{{ tr(e, 'title') }}</b><div class="small text-secondary">{{ date(e.starts_on) }}</div></div><button type="button" class="btn btn-sm btn-outline-primary" @click="making = { event: e }">{{ t('Add pictures', 'Weka picha') }}</button></div><button v-if="page.data.waiting.length > 4 && !all" type="button" class="btn btn-link px-0" @click="all = true">{{ t('Show more', 'Onyesha zaidi') }}</button></div></section>

        <section v-if="next.length"><h2 class="h3 mb-3">{{ t('Coming up', 'Yanayokuja') }}</h2><div class="next"><RouterLink v-for="p in next" :key="p.id" :to="inside ? { name: 'activities', query: { event: p.id } } : { path: '/', query: { event: p.id }, hash: '#special' }"><span class="day"><b>{{ p.month_only ? date(p.starts_on, true).slice(0, 3) : Number(p.starts_on.slice(8)) }}</b>{{ p.month_only ? p.starts_on.slice(0, 4) : date(p.starts_on, true).split(' ')[0].slice(0, 3) }}</span><span><strong>{{ tr(p, 'title') }}</strong><small>{{ date(p.starts_on, p.month_only) }}<template v-if="p.start_time">, {{ clock(p.start_time) }}</template></small></span></RouterLink></div></section>

        <section><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 class="h3 mb-0">{{ t('What we did, in pictures', 'Tuliyofanya, kwa picha') }}</h2><div v-if="years.length > 1" class="d-flex flex-wrap gap-2" role="group" :aria-label="t('Year', 'Mwaka')"><button type="button" class="btn btn-sm" :class="year ? 'btn-outline-primary' : 'btn-dark'" :aria-pressed="!year" @click="year = null">{{ t('All', 'Zote') }}</button><button v-for="y in years" :key="y" type="button" class="btn btn-sm" :class="year === y ? 'btn-dark' : 'btn-outline-primary'" :aria-pressed="year === y" @click="year = y">{{ y }}</button></div></div>
            <p v-if="page.ready && !first" class="mb-0">{{ page.data.can_add && inside ? t('There are no pictures yet. Choose an event above, or press New album.', 'Bado hakuna picha. Chagua tukio hapo juu, au bonyeza Albamu mpya.') : t('Pictures of our events will be here soon.', 'Picha za matukio yetu zitakuwa hapa hivi karibuni.') }}</p>
            <AlbumCard v-if="first" :album="first" :to="link(first.id)" big class="mb-4" /><div class="grid"><AlbumCard v-for="x in rest" :key="x.id" :album="x" :to="link(x.id)" /></div></section>
        <AlbumForm v-if="making" :event="making.event" @close="making = null" @saved="made" />
    </div>
</template>

<style scoped>
.back { display: inline-block; padding: .5rem 0; font-weight: 700; } .when { color: var(--t-act); font-weight: 700; margin-bottom: .5rem; } .about { white-space: pre-line; max-width: 46em; font-size: 1.1rem; }
.tools { display: grid; gap: .7rem; padding: 1rem; border-radius: .9rem; border: 2px dashed var(--c-line); background: var(--c-card); } .tools.over { border-color: var(--k-act); background: var(--c-soft); } .bad { color: var(--t-bad); font-weight: 700; } .btn .icon { margin-right: .3rem; }
.photos { display: flex; flex-wrap: wrap; gap: 5px; --h: 130px; } .photos button { flex: calc(var(--r) * 100) 1 calc(var(--r) * var(--h)); aspect-ratio: var(--r); max-height: calc(var(--h) * 1.9); padding: 0; border: 0; border-radius: .35rem; overflow: hidden; background: var(--c-soft); cursor: zoom-in; } .photos::after { content: ''; flex: 1000 1 0; } .photos img { display: block; width: 100%; height: 100%; object-fit: cover; -webkit-touch-callout: none; } .photos button:focus-visible { outline: 3px solid var(--k-gold); outline-offset: 2px; }
.next { display: grid; gap: .8rem; } .next a { display: flex; gap: .9rem; align-items: center; color: inherit; text-decoration: none; } .day { flex: none; width: 66px; height: 66px; display: grid; place-content: center; justify-items: center; border-radius: .8rem; background: var(--k-gold); color: var(--k-ink); font-weight: 700; line-height: 1.1; } .day b { font-size: 1.6rem; line-height: 1; } .next strong { display: block; font-size: 1.15rem; line-height: 1.2; } .next small { color: var(--t-dim); font-size: 1rem; }
.grid { display: grid; gap: 1.8rem 1.6rem; } .pick { display: flex; gap: .7rem; align-items: center; padding: .8rem 1rem; border: 1px solid var(--c-line); border-radius: .7rem; } .pick.on { border-color: var(--k-act); background: var(--c-soft); } .pick input { flex: none; margin: 0; }
@media (min-width: 640px) { .next, .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .photos { --h: 200px; } } @media (min-width: 1100px) { .grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } .next { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
</style>

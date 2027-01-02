<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { act, clockNow, me, store, usePage } from '../store';
import { clock, date, locale, named, t, today, tr, weekday } from '../i18n';
import { bring, columns } from '../fit';
import Icon from './Icon.vue';
import LegalText from './LegalText.vue';
import MeetingLink from './MeetingLink.vue';
import ProgrammeEditor from './ProgrammeEditor.vue';
/** What is on this week, read from the calendar (App\Services\Calendar: events and lessons of classes), and the special programmes to come: a picture, what it is, who coordinates it, and signing up. */
const page = usePage('public/programmes', { week: { when: 'this', rows: [] }, weekly: [], special: [] });
// On now, for someone who has not logged in: the button leads to logging in, and never carries the link.
const onNow = (p) => p.meeting && p.meeting.at * 1000 <= clockNow.value && p.meeting.until * 1000 > clockNow.value;
const noLink = (p) => p.kind !== 'class' && me.value?.role === 'admin' && !p.online && /mtandao|online/i.test(`${p.title_sw} ${p.details_sw ?? ''} ${p.title_en}`);
// The words of a weekly event belong to all its days.
const change = (p) => { editing.value = p.kind === 'weekly' ? page.data.weekly.find((w) => w.id === p.session) : p; };
const editing = ref(null); const saved = async () => { editing.value = null; await page.reload(); };
// The card shows the first words only, without the marks for headings and lists.
const plain = (x) => (x ?? '').replace(/^\s*(## |- )/gm, '');
const open = ref(null); const gate = ref(null);
const active = computed(() => me.value?.status === 'active');
const day = (p) => `${p.month_only ? '' : p.starts_on === today() ? `${t('Today', 'Leo')}, ` : ''}${p.month_only ? '' : weekday(p.starts_on) + ' '}${date(p.starts_on, p.month_only)}${p.ends_on ? ` – ${date(p.ends_on)}` : ''}`;
const when = (p) => [day(p), p.start_time && clock(p.start_time), p.kind === 'special' && p.online && t('Online', 'Mtandaoni')].filter(Boolean).join(' · ');
const shot = (p) => (locale.lang === 'en' && p.picture_en) || p.picture;
// Without a picture, the date itself is the picture.
const big = (p) => (p.month_only || (p.kind === 'special' && p.starts_on > page.data.week.to) ? date(p.starts_on.slice(0, 7) + '-01', true).split(' ') : [weekday(p.starts_on), p.start_time ? clock(p.start_time) : date(p.starts_on)]);
const wa = (p) => `https://wa.me/${p.coordinator_phone.replace(/\D/g, '')}?text=${encodeURIComponent(t(`Shalom, I would like to know more about: ${p.title_en}`, `Shalom, naomba maelezo zaidi kuhusu: ${p.title_sw}`))}`;
const all = () => [...page.data.week.rows, ...page.data.special];
const sign = async (p) => {
    if (!active.value) { gate.value = p; open.value = null; return; }
    if (await act('POST', `activities/${p.sign}/going`, { going: !p.going })) { await page.reload(); if (open.value) open.value = all().find((x) => x.sign === p.sign) ?? null; }
};
// Closes the window and opens the class, where joining begins (PublicClasses.vue).
const toClass = async (id) => { open.value = null; await nextTick(); window.dispatchEvent(new CustomEvent('kdtc-class', { detail: id })); };
// Whoever logs in is signed up at once (App.vue).
const remember = () => { try { sessionStorage.setItem('kdtc-programme', String(gate.value.sign)); } catch { /* private mode */ } };
// Someone pressed this event in the gallery (/?event=5): its window opens, with its card behind it.
const route = useRoute(); let shown = null;
watch(() => [page.ready, route.query.event], async () => {
    const p = page.ready && route.query.event && all().find((x) => x.kind === 'special' && x.id === Number(route.query.event)); if (!p || shown === p.id) return;
    shown = p.id; await nextTick(); const card = document.getElementById(`event-${p.id}`); if (card) bring(card, 'center'); open.value = p;
}, { immediate: true });
const title = computed(() => ({ this: t('This week', 'Wiki hii'), next: t('Next week', 'Wiki ijayo'), later: t('Coming next', 'Yanayofuata') })[page.data.week.when]);
// A special event in its own week stands there, and not a second time below.
const groups = computed(() => [['programmes', title.value, page.data.week.rows], ['special', t('Special programmes', 'Programu maalum'), page.data.special.filter((p) => !page.data.week.rows.some((x) => x.key === p.key))]].filter((g) => g[2].length));
</script>

<template>
    <section v-if="groups.length" id="programmes" class="band"><div class="container-xl"><div v-for="[id, title, rows] in groups" :id="id === 'special' ? id : undefined" :key="id" class="group"><h2>{{ title }}</h2><p v-if="id === 'programmes' && page.data.week.when !== 'this'" class="mb-3">{{ t('Nothing more is planned for this week.', 'Hakuna tukio lililobaki wiki hii.') }}</p><p v-if="rows.length > 2" class="small text-secondary mb-2 d-md-none">{{ t('Swipe left to see them all.', 'Peleka kushoto uone zote.') }}</p>
        <div class="cards" :class="{ flat: rows.length <= 2 }" :style="{ '--n': rows.length <= 2 ? rows.length : columns(rows.length, [4, 3]) }"><article v-for="(p, n) in rows" :id="p.kind === 'special' ? p.key : undefined" :key="p.key"><button type="button" class="shot" :class="'c' + (n % 4)" :aria-label="t('Read about ', 'Soma kuhusu ') + tr(p, 'title')" @click="open = p"><img v-if="p.picture" :src="shot(p)" alt="" loading="lazy"><span v-else class="big"><b>{{ big(p)[0] }}</b><span>{{ big(p)[1] }}</span></span></button>
            <div class="body"><p class="when">{{ when(p) }}</p><h3>{{ tr(p, 'title') }}</h3><p v-if="tr(p, 'details') || tr(p, 'about')" class="text">{{ tr(p, 'details') || plain(tr(p, 'about')) }}</p>
                <template v-if="p.meeting"><MeetingLink v-if="active" :meeting="p.meeting" class="meet-in" @due="page.reload" /><button v-else-if="onNow(p)" type="button" class="btn btn-gold meet-in" @click="gate = p">● {{ t('On now. Log in and join', 'Linaendelea sasa. Ingia ujiunge') }}</button></template><button v-if="noLink(p)" type="button" class="add-link" @click="change(p)">{{ t('No meeting link yet. Add it', 'Bado hakuna link ya mkutano. Iweke') }}</button><div class="acts"><button v-if="p.kind === 'class'" type="button" class="btn btn-primary" @click="toClass(p.class.id)">{{ p.class.enrolling ? t('Join the class', 'Jiunge na darasa') : t('See the class', 'Tazama darasa') }}</button><button v-if="p.sign" type="button" class="btn" :class="p.going ? 'btn-outline-primary' : 'btn-primary'" :disabled="store.busy" @click="sign(p)">{{ p.going ? '✓ ' + t('Signed up', 'Umejisajili') : t('Sign up', 'Jisajili') }}</button><button type="button" class="btn btn-outline-primary" @click="open = p">{{ t('Read more', 'Soma zaidi') }}</button></div><button v-if="me?.role === 'admin' && p.kind !== 'class'" type="button" class="btn btn-sm btn-outline-primary mt-2" @click="change(p)">{{ t('Change words, link and picture', 'Badili maneno, link na picha') }}</button></div></article></div></div></div>

        <ProgrammeEditor v-if="editing" :programme="editing" @close="editing = null" @saved="saved" />
        <AppModal v-if="open" wide :title="tr(open, 'title')" @close="open = null"><div class="read" :class="{ pic: open.picture }"><div class="aside"><img v-if="open.picture" :src="shot(open)" alt="" class="w-100 rounded mb-3"><p class="fw-bold mb-2">{{ when(open) }}</p><MeetingLink v-if="active && open.meeting" :meeting="open.meeting" big class="mb-3" @due="page.reload" /><p v-if="tr(open, 'details')" class="mb-3">{{ tr(open, 'details') }}</p></div><div><LegalText :text="tr(open, 'about')" />
            <div v-if="open.class" class="klass"><div>{{ open.kind === 'class' ? t('Class', 'Darasa') : t('Class of this programme', 'Darasa la programu hii') }}<b class="d-block fs-5">{{ named(open.class) }}</b><span class="small">{{ (open.class.starts_on > today() ? t('Starts ', 'Linaanza ') : t('Started ', 'Lilianza ')) + date(open.class.starts_on) }}</span></div><button type="button" class="btn btn-gold" @click="toClass(open.class.id)">{{ open.class.enrolling ? t('Go to the class and join', 'Nenda kwenye darasa ujiunge') : t('See the class', 'Tazama darasa') }}</button></div>
            <div v-if="open.coordinator" class="coord"><div>{{ t('Coordinator', 'Mratibu') }}<b class="d-block fs-5">{{ open.coordinator }}</b></div><div v-if="open.coordinator_phone" class="d-flex gap-2"><a class="btn btn-primary btn-sm" :href="`tel:${open.coordinator_phone}`"><Icon name="phone" /> {{ t('Call', 'Piga simu') }}</a><a class="btn btn-primary btn-sm wa" :href="wa(open)" target="_blank" rel="noopener"><Icon name="whatsapp" /> WhatsApp</a></div></div>
            <button v-if="open.sign" type="button" class="btn w-100 mt-3" :class="open.going ? 'btn-outline-primary' : 'btn-primary'" :disabled="store.busy" @click="sign(open)">{{ open.going ? t('Take my name off', 'Ondoa jina langu') : open.kind === 'special' ? t('Sign up for this programme', 'Jisajili kwenye programu hii') : t('Sign up for ', 'Jisajili kwa ') + date(open.starts_on) }}</button></div></div></AppModal>

        <AppModal v-if="gate" :title="t('Sign up: ', 'Jisajili: ') + tr(gate, 'title')" @close="gate = null"><template v-if="me"><p class="mb-0">{{ t('An administrator has not approved your membership yet. After that you can sign up here.', 'Msimamizi bado hajaidhinisha uanachama wako. Akishaidhinisha, utaweza kujisajili hapa.') }}</p></template><template v-else><p>{{ t('Are you a KDTC member?', 'Je, wewe ni mwanachama wa KDTC?') }}</p><div class="d-grid gap-2"><RouterLink class="btn btn-primary" to="/login" @click="remember">{{ t('Yes, log in and sign me up', 'Ndiyo, niingie nijisajili') }}</RouterLink><RouterLink class="btn btn-outline-primary" :to="{ name: 'register', query: { programme: gate.sign } }">{{ t('Not yet, become a member', 'Bado, nijisajili kuwa mwanachama') }}</RouterLink></div><p class="small text-secondary mb-0 mt-3">{{ t('Membership is free. Once you are approved, your name is put on this programme by itself.', 'Uanachama ni bure. Ukishaidhinishwa, jina lako litaingia kwenye programu hii lenyewe.') }}</p></template></AppModal></section>
</template>

<style scoped>
.meet-in, .add-link { margin: .7rem 0; } .add-link { min-height: 44px; padding: .4rem .8rem; border: 1px dashed var(--t-warn); border-radius: .5rem; background: var(--c-note); color: var(--t-warn); font-weight: 700; text-align: left; }
.band { padding: clamp(34px, 3.6vw, 54px) 0; } h2 { font-size: clamp(32px, 4vw, 46px); margin-bottom: 1.1rem; } .group + .group { margin-top: clamp(2rem, 3.4vw, 2.8rem); }
.cards { display: grid; gap: 1.25rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 290px), 1fr)); } article { display: flex; flex-direction: column; background: var(--c-card); border-radius: .9rem; overflow: hidden; }
.shot { display: block; width: 100%; aspect-ratio: 16 / 9; padding: 0; border: 0; overflow: hidden; color: var(--k-cream); } .shot img { width: 100%; height: 100%; object-fit: cover; transition: transform .3s; } .shot:hover img { transform: scale(1.04); } .c0 { background: var(--k-teal); } .c1 { background: var(--k-gold); color: var(--k-ink); } .c2 { background: var(--k-act); } .c3 { background: #8a4b2d; }
.big { display: grid; align-content: end; justify-items: start; height: 100%; padding: 1.1rem 1.25rem; text-align: left; } .big b { font-size: 2.5rem; font-weight: 900; line-height: 1; } .big span { font-size: 1.35rem; font-weight: 700; }
.body { display: flex; flex-direction: column; flex: 1; padding: 1.1rem 1.25rem 1.2rem; } .when { margin: 0 0 .3rem; color: var(--t-act); font-weight: 800; } h3 { font-size: 1.45rem; line-height: 1.15; margin-bottom: .35rem; } .text { margin: 0 0 .9rem; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
.btn.wa { background: #0f7a45; border-color: #0f7a45; } .acts { margin-top: auto; display: flex; gap: .6rem; } .acts .btn { flex: 1 1 0; min-width: 0; padding-inline: .5rem; white-space: nowrap; }
@media (max-width: 575px) { .shot:has(.big) { aspect-ratio: 3 / 1; } .big { padding: .8rem 1.25rem; } .big b { font-size: 2.1rem; } .big span { font-size: 1.15rem; } }
.btn .icon { margin-right: .4rem; } .klass { display: grid; gap: .8rem; background: var(--k-teal); color: var(--k-cream); border-radius: .7rem; padding: 1rem; margin-bottom: .8rem; } .coord .btn { flex: 1; white-space: nowrap; } .coord > .d-flex { flex: 1 1 240px; } .coord { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .8rem; background: var(--c-soft); border-radius: .7rem; padding: .9rem 1rem; }
@media (min-width: 992px) { .cards { grid-template-columns: repeat(var(--n), minmax(0, 1fr)); } .cards:not(.flat):not(:has(img)) .shot { aspect-ratio: 2 / 1; } .flat article { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); max-width: 940px; } .flat .shot { aspect-ratio: auto; height: 100%; min-height: 215px; } /* A poster has words up to its edges: shown whole, never cut. */ .flat .shot:has(img) { display: grid; place-items: center; min-height: 0; background: var(--k-deep); } .flat .shot img { height: auto; aspect-ratio: 16 / 9; } .big b { font-size: 2.2rem; } .read.pic { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); gap: 1.8rem; } .read.pic .aside { position: sticky; top: 0; align-self: start; } }
/* More than two on a phone: one row to swipe, instead of a very long page. */
@media (max-width: 767px) { .cards:not(.flat) { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; margin: 0 -12px; padding: 0 12px 10px; gap: .9rem; } .cards:not(.flat) > article { flex: 0 0 84%; scroll-snap-align: center; } .cards:not(.flat) .shot:has(.big) { aspect-ratio: 16 / 9; } }
</style>

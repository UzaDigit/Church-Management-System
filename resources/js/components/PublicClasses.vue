<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, clockNow, me, phase, say, store } from '../store';
import Icon from './Icon.vue';
import ClassCard from './ClassCard.vue';
import ShareClass from './ShareClass.vue';
import ShareLink from './ShareLink.vue';
import LibraryShelf from './LibraryShelf.vue';
import { clock, date, named, span, t, today, tr, undated, weekday } from '../i18n';
import { bring, columns } from '../fit';
/** Classes and library on the public page. Every class is one cover, its lessons can be seen; opening anything begins with membership. */
const router = useRouter(); const route = useRoute();
const data = ref(null); const gate = ref(null); const open = ref(null);
// Someone followed a shared link (/darasa/5, /maktaba/2, /maktaba/somo/7, all sent here by the router). An older teaching is not in the list, so it is asked for.
const asked_for = () => (route.query.kifaa ? `?item=${Number(route.query.kifaa)}` : route.query.mfululizo ? `?series=${Number(route.query.mfululizo)}` : '');
const found = ref(null);
const follow = async () => {
    const q = route.query; const d = data.value; if (!d) return;
    const put = async (id, block) => { await nextTick(); const el = document.getElementById(id); if (el) bring(el, block); return !!el; };
    if (q.darasa) { const c = d.classes.find((x) => x.id === Number(q.darasa)); if (c) shown.value = c.id; else say(t('This class has ended or is not open now. See the others.', 'Darasa hili limemalizika au halipo wazi sasa. Tazama mengine.')); await put(c ? 'class-open' : 'classes'); }
    else if (q.mfululizo) { open.value = Number(q.mfululizo); await put('library'); }
    else if (q.kifaa) { const id = Number(q.kifaa); found.value = id; const home = d.series.find((s) => s.items.some((r) => r.id === id)); if (home) open.value = home.id; if (!home && !d.library.some((r) => r.id === id)) say(t('This teaching is no longer in the library.', 'Fundisho hili halipo tena kwenye maktaba.')); await put(`item-${id}`, 'center') || await put('library'); }
};
const get = async () => { try { data.value = await api('GET', `public/classes${asked_for()}`); } catch { data.value ??= { classes: [], library: [], needed: 7 }; } };
onMounted(async () => { await get(); follow(); });
watch(() => [route.query.darasa, route.query.mfululizo, route.query.kifaa].join(), async (x) => { if (x !== ',,') { await get(); follow(); } });
// The server opens a week when its time comes.
let asked = 0; watch(clockNow, () => { if (Date.now() - asked > 20000 && data.value?.classes.some((c) => c.weeks.some((w) => !w.active && !w.ended && phase(w) !== 'soon'))) { asked = Date.now(); get(); } });
const centre = (id) => store.state.public.centres.find((c) => c.id === id)?.name;
const active = computed(() => me.value?.status === 'active');
const join = (c) => (active.value ? router.push('/app/classes') : (gate.value = { kind: 'join', c }));
const ask = (kind, c = null) => (active.value ? router.push(c ? '/app/classes' : '/app/library') : (gate.value = { kind, c }));
const verb = { video: () => t('watch', 'kutazama'), audio: () => t('listen', 'kusikiliza') };
const reason = computed(() => (gate.value.kind === 'join' ? t('To join this class, first register as a KDTC member.', 'Ili ujiunge na darasa hili, jisajili kwanza kuwa mwanachama wa KDTC.') : t(`To ${verb[gate.value.kind]?.() ?? 'read or open'} this, first register as a KDTC member.`, `Ili ${verb[gate.value.kind]?.() ?? 'kusoma au kufungua'}, jisajili kwanza kuwa mwanachama wa KDTC.`)));
// Each class is one cover. Its lessons open below when it is pressed, one class at a time, so that many classes stay easy to look through.
const shown = ref(null); const current = computed(() => data.value.classes.find((c) => c.id === shown.value) ?? null);
const enter = async (c, always = false) => { const same = shown.value === c.id && !always; shown.value = same ? null : c.id; await nextTick(); document.getElementById(same ? `class-${c.id}` : 'class-open')?.scrollIntoView({ block: same ? 'center' : 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); };
// "Go to the class" in a programme leads here.
const called = (e) => { const c = data.value?.classes.find((x) => x.id === e.detail); if (c) enter(c, true); };
onMounted(() => addEventListener('kdtc-class', called)); onBeforeUnmount(() => removeEventListener('kdtc-class', called));
// One lesson stands large above the cards: the one that was clicked, or the newest that anyone may read, or the next to come.
const picked = ref({});
const seen = (c) => c.weeks.find((w) => w.week === picked.value[c.id]) ?? c.weeks.filter((w) => w.read).at(-1) ?? c.weeks.find((w) => !w.ended && phase(w) !== 'held') ?? c.weeks.at(-1);
const pick = (c, w) => { picked.value = { ...picked.value, [c.id]: w.week }; const box = document.getElementById(`panel-${c.id}`); const top = box?.getBoundingClientRect().top ?? 0; if (top < 120) scrollTo({ top: scrollY + top - 135, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); };
const at = (w) => `${weekday(w.held_on)} ${date(w.held_on)}` + (w.start_time ? `, ${span(w.start_time, current.value?.length)}` : '');
const moment = (w) => (undated(w) ? t('The date will be announced', 'Tarehe itatangazwa') : w.ended ? t('Held on ', 'Lilifanyika ') + date(w.held_on) : phase(w) === 'live' ? t('On now', 'Linaendelea sasa') : phase(w) === 'held' ? t('Held on ', 'Lilifanyika ') + date(w.held_on) : t('Begins ', 'Litaanza ') + at(w));
const about = (c, w) => (w.ended || phase(w) === 'held' ? t('This lesson has been taught. Join the class and go on with the lessons that remain.', 'Somo hili limeshafundishwa. Jiunge na darasa uendelee na masomo yaliyobaki.') : w.active ? t('This lesson is open for the students of the class. Join, and learn with them.', 'Somo hili limefunguliwa kwa wanafunzi wa darasa. Jiunge ujifunze pamoja nao.') : t('This lesson has not begun yet. Join the class now, so that you are ready when its day comes.', 'Somo hili bado halijaanza. Jiunge na darasa sasa, ili uwe tayari siku yake ikifika.'));
// In a class without dates no lesson is "the next one", so all of them are shown clearly.
const shut = (w) => !w.active && !w.ended && !undated(w);
const hide = (e) => { e.target.style.display = 'none'; };
</script>

<template>
    <section v-if="data?.classes.length || data?.finished?.length" id="classes" class="band"><div class="container-xl">
        <h2>{{ t('Classes', 'Madarasa') }}</h2><p class="lead">{{ t(`Take at least ${data.needed} lessons of a class and pass its test to graduate and receive its certificate.`, `Hudhuria angalau masomo ${data.needed} ya darasa na ufaulu jaribio lake, uhitimu na upate cheti chake.`) }}</p>
        <p v-if="data.classes.length > 2" class="small text-secondary mb-2 d-sm-none">{{ t('Swipe left to see them all.', 'Peleka kushoto uone zote.') }}</p>
        <div class="covers" :class="{ many: data.classes.length > 2, one: data.classes.length === 1 }" :style="{ '--n': columns(data.classes.length, [3, 4]) }"><ClassCard v-for="(c, i) in data.classes" :id="`class-${c.id}`" :key="c.id" :c="c" :tone="i" :big="data.classes.length === 1" :open="shown === c.id" controls="class-open" @open="enter(c)"><button v-if="c.enrolling" type="button" class="btn btn-outline-primary" @click="join(c)">{{ t('Join', 'Jiunge') }}</button><span v-else class="badge b-plain align-self-center">{{ t('Not taking new students', 'Halipokei wapya') }}</span><ShareClass :c="c" /></ClassCard></div>
        <article v-for="c in current ? [current] : []" id="class-open" :key="c.id" class="klass mt-4" tabindex="-1">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><h3 class="h2 mb-0">{{ named(c) }}</h3><div class="d-flex flex-wrap gap-2"><ShareClass :c="c" /><button type="button" class="btn btn-outline-primary" @click="enter(c)">{{ t('Close the lessons', 'Funga masomo') }}</button></div></div><p v-if="data.classes.length > 1 && named(c, 'about')" class="words about">{{ named(c, 'about') }}</p>
            <div :id="`panel-${c.id}`" class="taste" aria-live="polite"><img v-if="seen(c).picture" :key="seen(c).week" :src="t(seen(c).picture_en ?? seen(c).picture, seen(c).picture)" alt="" @error="hide"><div v-else class="none">{{ seen(c).week }}</div><div :key="`w${seen(c).week}`"><h4>{{ c.kind === 'journey' ? t('Week ', 'Wiki ya ') : t('Lesson ', 'Somo la ') }}{{ seen(c).week }}<template v-if="tr(seen(c), 'title') && !/\d$/.test(tr(seen(c), 'title'))">: {{ tr(seen(c), 'title') }}</template></h4>
                <p class="sub">{{ [t(seen(c).verse_en ?? seen(c).verse, seen(c).verse), moment(seen(c)), seen(c).teacher].filter(Boolean).join(' · ') }}</p><p class="say">{{ t(seen(c).about_en, seen(c).about) || (seen(c).read ? t(seen(c).read.first_en, seen(c).read.first) : about(c, seen(c))) }}</p>
                <div class="d-flex flex-wrap gap-2"><RouterLink v-if="seen(c).read" class="btn btn-gold" :to="`/somo/${seen(c).read.id}`"><Icon name="book" class="me-2" />{{ t('Read this lesson free', 'Soma somo hili bure') }}</RouterLink><button v-if="c.enrolling && !seen(c).read" type="button" class="btn btn-gold" @click="join(c)">{{ t('Join this class', 'Jiunge na darasa hili') }}</button></div></div></div>
            <div class="weeks" :style="{ '--n': c.kind === 'journey' ? 5 : columns(c.weeks.length, [4, 5]) }"><button v-for="w in c.weeks" :key="w.week" type="button" class="card" :class="{ shut: shut(w), ended: w.ended }" :aria-pressed="w === seen(c)" :aria-controls="`panel-${c.id}`" @click="pick(c, w)">
                <span class="shot"><img v-if="w.picture" :src="t(w.picture_en ?? w.picture, w.picture)" alt="" loading="lazy" @error="hide"><span class="week-no">{{ w === seen(c) ? '✓ ' : '' }}{{ c.kind === 'journey' ? t('Week', 'Wiki') : t('Lesson', 'Somo') }} {{ w.week }}</span><span v-if="w.ended" class="over">{{ t('Ended', 'Limemalizika') }}</span><span v-else-if="phase(w) === 'live'" class="over now">{{ t('On now', 'Linaendelea sasa') }}</span><span v-else-if="phase(w) === 'held'" class="over">{{ t('Held', 'Limefanyika') }}</span></span>
                <span class="card-body"><span class="d-block" :class="{ blur: shut(w) }"><b class="h5 d-block mb-1">{{ tr(w, 'title') }}</b><span class="d-block small text-secondary">{{ [t(w.verse_en ?? w.verse, w.verse), w.teacher && t('Teacher: ', 'Mwalimu: ') + w.teacher].filter(Boolean).join(' · ') }}</span></span>
                    <span class="d-block small mt-1"><b v-if="w.ended">{{ t('This lesson ended. It was held on ', 'Somo hili limemalizika. Lilifanyika ') + date(w.held_on) }}</b><b v-else-if="phase(w) === 'live'">{{ t('Today', 'Leo') }}<template v-if="w.start_time">, {{ clock(w.start_time) }}</template></b><span v-else-if="phase(w) === 'held'">{{ t('Held on ', 'Lilifanyika ') + date(w.held_on) }}</span><template v-else-if="undated(w)" /><b v-else>{{ t('Begins ', 'Litaanza ') + date(w.held_on) }}<template v-if="w.start_time">, {{ clock(w.start_time) }}</template></b></span></span></button></div>
            <p v-if="c.weeks.length > 1" class="small text-secondary mt-2 mb-0 d-lg-none">{{ t('Swipe left to see all the lessons. Press one to read what it is about.', 'Peleka kushoto uone masomo yote. Bonyeza moja usome linahusu nini.') }}</p>
        </article>
        <div v-if="data.finished?.length"><h3 class="h4">{{ t('Classes that have ended', 'Madarasa yaliyomalizika') }}</h3><div v-for="c in data.finished" :key="c.id" class="list-row"><div><b>{{ named(c) }}</b><div class="small text-secondary">{{ [centre(c.centre_id), c.teacher && t('Teacher: ', 'Mwalimu: ') + c.teacher, t('started ', 'lilianza ') + date(c.starts_on), c.count && c.count + ' ' + t('students', 'wanafunzi')].filter(Boolean).join(' · ') }}</div></div><span class="badge b-plain">{{ t('Ended', 'Limemalizika') }}</span></div></div></div></section>

    <section v-if="data?.library.length || data?.series?.length" id="library" class="band soft"><div class="container-xl"><div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3"><div><h2>{{ t('Library', 'Maktaba') }}</h2><p class="lead mb-0">{{ t('Teaching to watch, listen to and read, whenever you have time.', 'Mafundisho ya kutazama, kusikiliza na kusoma, wakati wowote unaoupata.') }}</p></div><ShareLink to="/maktaba" :label="t('Share the library', 'Shiriki maktaba')" :title="t('KDTC library', 'Maktaba ya KDTC')" :text="t('KDTC library: teaching to watch, listen to and read.', 'Maktaba ya KDTC: mafundisho ya kutazama, kusikiliza na kusoma.')" /></div>
        <LibraryShelf :series="data.series ?? []" :items="data.library" :chosen="open" :marked="found" :few="6" @choose="open = $event" @open="ask($event.kind)" /></div></section>

    <AppModal v-if="gate" :title="me ? t('Almost there', 'Bado kidogo') : t('Register first', 'Jisajili kwanza')" @close="gate = null">
        <template v-if="me"><p class="mb-0">{{ t('Your membership is waiting for approval. After that, the classes and all materials open for you.', 'Uanachama wako unasubiri kuidhinishwa. Kisha madarasa na vifaa vyote vitafunguka kwako.') }}</p></template>
        <template v-else><p class="fs-5">{{ reason }}</p><p class="text-secondary">{{ t('It is free and takes two minutes. An administrator then approves you.', 'Ni bure na inachukua dakika mbili. Kisha msimamizi atakuidhinisha.') }}<template v-if="gate.c?.enrolling">{{ ' ' + t(`You will be added to “${named(gate.c)}” automatically.`, `Utaingizwa kwenye "${named(gate.c)}" moja kwa moja.`) }}</template></p>
            <div class="d-flex flex-wrap gap-2"><RouterLink class="btn btn-primary" :to="{ name: 'register', query: gate.c?.enrolling ? { class: gate.c.id } : {} }">{{ t('Register as a member', 'Jisajili uwe mwanachama') }}</RouterLink><RouterLink class="btn btn-outline-primary" to="/login">{{ t('I am already a member', 'Tayari ni mwanachama') }}</RouterLink></div></template></AppModal>
</template>

<style scoped>
@media (max-width: 639px) { .covers.many { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; margin: 0 -12px; padding: 5px 12px 10px; gap: .9rem; } .covers.many > * { flex: 0 0 84%; scroll-snap-align: center; } }
.covers { display: grid; gap: 1.2rem; } @media (min-width: 640px) { .covers:not(.one) { grid-template-columns: repeat(2, minmax(0, 1fr)); } } @media (min-width: 992px) { .covers:not(.one) { grid-template-columns: repeat(var(--n), minmax(0, 1fr)); } }
.klass { outline: 0; scroll-margin-top: 150px; }
.band { padding: clamp(34px, 3.6vw, 54px) 0; } .band h2 { font-size: clamp(32px, 4vw, 46px); } .soft { background: var(--c-soft); } .about { max-width: 48em; } .lead { max-width: 44em; margin-bottom: 1.1rem; }
.weeks { padding-top: 6px; display: grid; grid-template-columns: repeat(var(--n, 4), minmax(0, 1fr)); gap: 1rem; } .weeks > .card { max-width: 420px; } .card { overflow: hidden; } .band article:last-of-type { margin-bottom: 0 !important; }
.shot { position: relative; display: block; width: 100%; aspect-ratio: 16 / 9; border: 0; padding: 0; background: linear-gradient(135deg, #1C3D47, #1F6B61); overflow: hidden; } .shot img { width: 100%; height: 100%; object-fit: cover; }
.week-no { position: absolute; left: .7rem; bottom: .7rem; background: var(--k-gold); color: var(--k-ink); font-weight: 900; border-radius: .4rem; padding: .1rem .6rem; } .over { position: absolute; right: .7rem; top: .7rem; background: var(--k-deep); color: #fff; font-weight: 800; border-radius: .4rem; padding: .1rem .6rem; } .over.now { background: var(--k-act); } .ended .shot img { filter: grayscale(1); opacity: .6; }  .shut .shot img { filter: blur(1.5px) saturate(.85); } 
.blur { filter: blur(1.1px); opacity: .65; } .taste { display: grid; gap: 1.1rem; margin-bottom: 1.2rem; padding: 1rem; border-radius: 1rem; background: var(--k-teal); color: var(--k-cream); } .taste img { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .6rem; display: block; } .taste .none { aspect-ratio: 16 / 9; display: grid; place-items: center; border-radius: .6rem; background: var(--k-deep); color: var(--k-gold); font-size: 5rem; font-weight: 900; } .taste .sub { color: var(--k-gold); font-weight: 700; font-size: 1rem; margin-bottom: .5rem; } button.card { padding: 0; color: inherit; font: inherit; text-align: left; cursor: pointer; } button.card .card-body { display: block; width: 100%; } button.card { overflow: visible; transition: translate .2s; } button.card .shot { border-radius: .7rem .7rem 0 0; } .week-no { background: #f4f1e6; color: #142E36; }
button.card[aria-pressed='true'] { border-color: var(--k-gold); box-shadow: 0 0 0 4px var(--k-gold); } button.card[aria-pressed='true']::before { content: ''; position: absolute; left: 50%; top: -15px; translate: -50% 0; border: 12px solid transparent; border-top: 0; border-bottom-color: var(--k-gold); } button.card[aria-pressed='true'] .week-no { background: var(--k-gold); color: var(--k-ink); } button.card[aria-pressed='true'] .blur { filter: none; opacity: 1; } button.card[aria-pressed='true'] .shot img { filter: none; }
@media (hover: hover) { button.card:not([aria-pressed='true']):hover { translate: 0 -3px; border-color: var(--t-act); } } .taste h4 { font-size: clamp(1.5rem, 2.6vw, 2.1rem); line-height: 1.1; margin-bottom: .5rem; } .taste p { font-size: 1.12rem; line-height: 1.5; margin-bottom: 1rem; display: -webkit-box; -webkit-line-clamp: 7; -webkit-box-orient: vertical; overflow: hidden; } @media (min-width: 720px) { .taste { grid-template-columns: minmax(0, 4fr) minmax(0, 7fr); gap: 2rem; align-items: center; padding: 1.2rem; } }
@media (max-width: 991px) { .weeks { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; margin: 0 -12px; padding: 16px 12px 12px; } .weeks > .card { flex: 0 0 min(80%, 280px); scroll-snap-align: center; } }
</style>

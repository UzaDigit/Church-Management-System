<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { api, clockNow, me, phase, store } from '../store';
import Icon from './Icon.vue';
import LibraryShelf from './LibraryShelf.vue';
import { clock, date, named, t, today, tr } from '../i18n';
import { columns } from '../fit';
/** Classes and library on the public page. Everything can be seen; opening anything begins with membership. */
const router = useRouter();
const data = ref(null); const gate = ref(null); const open = ref(null);
const get = async () => { try { data.value = await api('GET', 'public/classes'); } catch { data.value ??= { classes: [], library: [], needed: 7 }; } };
onMounted(get);
// The server opens a week when its time comes.
let asked = 0; watch(clockNow, () => { if (Date.now() - asked > 20000 && data.value?.classes.some((c) => c.weeks.some((w) => !w.active && !w.ended && phase(w) !== 'soon'))) { asked = Date.now(); get(); } });
const centre = (id) => store.state.public.centres.find((c) => c.id === id)?.name;
const active = computed(() => me.value?.status === 'active');
const join = (c) => (active.value ? router.push('/app/classes') : (gate.value = { kind: 'join', c }));
const ask = (kind, c = null) => (active.value ? router.push(c ? '/app/classes' : '/app/library') : (gate.value = { kind, c }));
const verb = { video: () => t('watch', 'kutazama'), audio: () => t('listen', 'kusikiliza') };
const reason = computed(() => (gate.value.kind === 'join' ? t('To join this class, first register as a KDTC member.', 'Ili ujiunge na darasa hili, jisajili kwanza kuwa mwanachama wa KDTC.') : t(`To ${verb[gate.value.kind]?.() ?? 'read or open'} this, first register as a KDTC member.`, `Ili ${verb[gate.value.kind]?.() ?? 'kusoma au kufungua'}, jisajili kwanza kuwa mwanachama wa KDTC.`)));
/** On a computer, several classes at once show one row each: the lesson of now and those around it. */
const full = ref([]); const wide = matchMedia('(min-width: 992px)'); const roomy = ref(wide.matches); const fit = () => { roomy.value = wide.matches; };
onMounted(() => wide.addEventListener('change', fit)); onBeforeUnmount(() => wide.removeEventListener('change', fit));
const many = computed(() => data.value.classes.length > 1);
const shown = (c) => { if (!roomy.value || !many.value || c.weeks.length <= 5 || full.value.includes(c.id)) return c.weeks; const i = c.weeks.findIndex((w) => !w.ended && phase(w) !== 'held'); const from = Math.min(Math.max(0, i < 0 ? c.weeks.length : i), c.weeks.length - 5); return c.weeks.slice(from, from + 5); };
const journeys = computed(() => data.value.classes.filter((c) => c.kind === 'journey'));
// The newest lesson that anyone may read stands above the others.
const featured = (c) => c.weeks.filter((w) => w.read).at(-1) ?? null;
const hide = (e) => { e.target.style.display = 'none'; };
</script>

<template>
    <section v-if="data?.classes.length || data?.finished?.length" id="classes" class="band"><div class="container-xl">
        <h2>{{ t('Classes', 'Madarasa') }}</h2><p v-if="journeys.length" class="lead">{{ t(`The Purpose Discovery Journey: ten weeks, ten classes. Take at least ${data.needed} and graduate with a certificate.`, `Safari ya Kugundua Kusudi: wiki kumi, madarasa kumi. Hudhuria angalau ${data.needed} uhitimu na upate cheti.`) }}</p>
        <article v-for="c in data.classes" :id="`class-${c.id}`" :key="c.id" class="klass mb-5" tabindex="-1">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><h3 class="h2 mb-1">{{ named(c) }}</h3><div class="text-secondary">{{ [centre(c.centre_id), c.teacher && t('Teacher: ', 'Mwalimu: ') + c.teacher, (c.starts_on > today() ? t('starts ', 'linaanza ') : t('started ', 'lilianza ')) + date(c.starts_on), c.count && c.count + ' ' + t('students', 'wanafunzi')].filter(Boolean).join(' · ') }}</div><p v-if="named(c, 'about')" class="words mt-2 mb-0 about">{{ named(c, 'about') }}</p></div>
                <button v-if="c.enrolling" class="btn btn-primary btn-lg" @click="join(c)">{{ t('Join this class', 'Jiunge na darasa hili') }}</button><span v-else class="badge b-plain">{{ t('Not taking new students', 'Halipokei wanafunzi wapya') }}</span></div>
            <RouterLink v-if="featured(c)" class="taste" :to="`/somo/${featured(c).read.id}`"><img v-if="featured(c).picture" :src="t(featured(c).picture_en ?? featured(c).picture, featured(c).picture)" alt="" loading="lazy" @error="hide"><div><h4>{{ c.kind === 'journey' ? t('Week ', 'Wiki ya ') : t('Lesson ', 'Somo la ') }}{{ featured(c).week }}: {{ tr(featured(c), 'title') }}</h4><p>{{ t(featured(c).read.first_en, featured(c).read.first) }}</p><span class="btn btn-gold"><Icon name="book" class="me-2" />{{ t('Read this lesson free', 'Soma somo hili bure') }}</span></div></RouterLink>
            <div class="weeks" :style="{ '--n': c.kind === 'journey' ? 5 : c.weeks.length > 5 && many && !full.includes(c.id) ? 5 : columns(c.weeks.length, [4, 5]) }"><div v-for="w in shown(c)" :key="w.week" class="card" :class="{ shut: !w.active && !w.ended, ended: w.ended }">
                <div class="shot"><img v-if="w.picture" :src="t(w.picture_en ?? w.picture, w.picture)" alt="" loading="lazy" @error="hide"><span class="week-no">{{ c.kind === 'journey' ? t('Week', 'Wiki') : t('Lesson', 'Somo') }} {{ w.week }}</span><span v-if="w.ended" class="over">{{ t('Ended', 'Limemalizika') }}</span><span v-else-if="phase(w) === 'live'" class="over now">{{ t('On now', 'Linaendelea sasa') }}</span><span v-else-if="phase(w) === 'held'" class="over">{{ t('Held', 'Limefanyika') }}</span></div>
                <div class="card-body"><div :class="{ blur: !w.active && !w.ended }"><h4 class="h5 mb-1">{{ tr(w, 'title') }}</h4><div class="small text-secondary">{{ [t(w.verse_en ?? w.verse, w.verse), w.teacher && t('Teacher: ', 'Mwalimu: ') + w.teacher].filter(Boolean).join(' · ') }}</div></div>
                    <div class="small mt-1"><b v-if="w.ended">{{ t('This lesson ended. It was held on ', 'Somo hili limemalizika. Lilifanyika ') + date(w.held_on) }}</b><b v-else-if="phase(w) === 'live'">{{ t('Today', 'Leo') }}<template v-if="w.start_time">, {{ clock(w.start_time) }}</template></b><span v-else-if="phase(w) === 'held'">{{ t('Held on ', 'Lilifanyika ') + date(w.held_on) }}</span><b v-else>{{ t('Begins ', 'Litaanza ') + date(w.held_on) }}<template v-if="w.start_time">, {{ clock(w.start_time) }}</template></b></div>
                    <RouterLink v-if="w.read && w !== featured(c)" class="again" :to="`/somo/${w.read.id}`"><Icon name="book" />{{ t('Read', 'Soma') }}</RouterLink><button v-else-if="w.has_notes && !w.read" type="button" class="again" @click="ask('document', c)">{{ t('Notes for members', 'Maelezo kwa wanachama') }}</button></div></div></div>
            <button v-if="many && c.weeks.length > 5" type="button" class="btn btn-sm btn-outline-primary mt-3 d-none d-lg-inline-flex" :aria-expanded="full.includes(c.id)" @click="full = full.includes(c.id) ? full.filter((x) => x !== c.id) : [...full, c.id]">{{ full.includes(c.id) ? t('Show fewer lessons', 'Punguza masomo') : t(`See all ${c.weeks.length} lessons`, `Tazama masomo yote ${c.weeks.length}`) }}</button>
            <p v-if="c.weeks.length > 1" class="small text-secondary mt-2 mb-0 d-lg-none">{{ t('Swipe left to see all the lessons.', 'Peleka kushoto uone masomo yote.') }}</p>
        </article>
        <div v-if="data.finished?.length"><h3 class="h4">{{ t('Classes that have ended', 'Madarasa yaliyomalizika') }}</h3><div v-for="c in data.finished" :key="c.id" class="list-row"><div><b>{{ named(c) }}</b><div class="small text-secondary">{{ [centre(c.centre_id), c.teacher && t('Teacher: ', 'Mwalimu: ') + c.teacher, t('started ', 'lilianza ') + date(c.starts_on), c.count && c.count + ' ' + t('students', 'wanafunzi')].filter(Boolean).join(' · ') }}</div></div><span class="badge b-plain">{{ t('Ended', 'Limemalizika') }}</span></div></div></div></section>

    <section v-if="data?.library.length || data?.series?.length" id="library" class="band soft"><div class="container-xl"><h2>{{ t('Library', 'Maktaba') }}</h2><p class="lead">{{ t('Teaching to watch, listen to and read, whenever you have time.', 'Mafundisho ya kutazama, kusikiliza na kusoma, wakati wowote unaoupata.') }}</p>
        <LibraryShelf :series="data.series ?? []" :items="data.library" :chosen="open" :few="6" @choose="open = $event" @open="ask($event.kind)" /></div></section>

    <AppModal v-if="gate" :title="me ? t('Almost there', 'Bado kidogo') : t('Register first', 'Jisajili kwanza')" @close="gate = null">
        <template v-if="me"><p class="mb-0">{{ t('Your membership is waiting for approval. After that, the classes and all materials open for you.', 'Uanachama wako unasubiri kuidhinishwa. Kisha madarasa na vifaa vyote vitafunguka kwako.') }}</p></template>
        <template v-else><p class="fs-5">{{ reason }}</p><p class="text-secondary">{{ t('It is free and takes two minutes. An administrator then approves you.', 'Ni bure na inachukua dakika mbili. Kisha msimamizi atakuidhinisha.') }}<template v-if="gate.c?.enrolling">{{ ' ' + t(`You will be added to “${named(gate.c)}” automatically.`, `Utaingizwa kwenye "${named(gate.c)}" moja kwa moja.`) }}</template></p>
            <div class="d-flex flex-wrap gap-2"><RouterLink class="btn btn-primary" :to="{ name: 'register', query: gate.c?.enrolling ? { class: gate.c.id } : {} }">{{ t('Register as a member', 'Jisajili uwe mwanachama') }}</RouterLink><RouterLink class="btn btn-outline-primary" to="/login">{{ t('I am already a member', 'Tayari ni mwanachama') }}</RouterLink></div></template></AppModal>
</template>

<style scoped>
.klass { outline: 0; scroll-margin-top: 150px; border-radius: .6rem; transition: box-shadow .4s; } .klass.found { box-shadow: 0 0 0 10px var(--bs-body-bg, #f4f1e6), 0 0 0 14px var(--k-gold); }
.band { padding: clamp(34px, 3.6vw, 54px) 0; } .band h2 { font-size: clamp(32px, 4vw, 46px); } .soft { background: var(--c-soft); } .about { max-width: 48em; } .lead { max-width: 44em; margin-bottom: 1.1rem; }
.weeks { display: grid; grid-template-columns: repeat(var(--n, 4), minmax(0, 1fr)); gap: 1rem; } .weeks > .card { max-width: 420px; } .card { overflow: hidden; } .band article:last-of-type { margin-bottom: 0 !important; }
.shot { position: relative; display: block; width: 100%; aspect-ratio: 16 / 9; border: 0; padding: 0; background: linear-gradient(135deg, #1C3D47, #1F6B61); overflow: hidden; } .shot img { width: 100%; height: 100%; object-fit: cover; }
.week-no { position: absolute; left: .7rem; bottom: .7rem; background: var(--k-gold); color: var(--k-ink); font-weight: 900; border-radius: .4rem; padding: .1rem .6rem; } .over { position: absolute; right: .7rem; top: .7rem; background: var(--k-deep); color: #fff; font-weight: 800; border-radius: .4rem; padding: .1rem .6rem; } .over.now { background: var(--k-act); } .ended .shot img { filter: grayscale(1); opacity: .6; } .ended .week-no { background: var(--c-soft); } .shut .shot img { filter: blur(1.5px) saturate(.85); } .shut .week-no { background: var(--c-soft); }
.blur { filter: blur(1.1px); opacity: .65; } .again { display: inline-flex; align-items: center; gap: .45rem; min-height: 44px; margin-top: .2rem; padding: 0; border: 0; background: none; color: var(--t-act); font-weight: 700; text-align: left; } .taste { display: grid; gap: 1.1rem; margin-bottom: 1.2rem; padding: 1rem; border-radius: 1rem; background: var(--k-teal); color: var(--k-cream); text-decoration: none; } .taste img { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .6rem; display: block; } .taste h4 { font-size: clamp(1.5rem, 2.6vw, 2.1rem); line-height: 1.1; margin-bottom: .5rem; } .taste p { font-size: 1.12rem; line-height: 1.5; margin-bottom: 1rem; display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; } @media (min-width: 720px) { .taste { grid-template-columns: minmax(0, 4fr) minmax(0, 7fr); gap: 2rem; align-items: center; padding: 1.2rem; } }
@media (max-width: 991px) { .weeks { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; margin: 0 -12px; padding: 0 12px 12px; } .weeks > .card { flex: 0 0 min(80%, 280px); scroll-snap-align: center; } }
</style>

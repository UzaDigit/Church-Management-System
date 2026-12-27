<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { api, clockNow, me, phase, store } from '../store';
import { KINDS } from '../labels';
import { clock, date, t, today, tr } from '../i18n';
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
const act = { video: () => t('Watch', 'Tazama'), audio: () => t('Listen', 'Sikiliza') };
const hide = (e) => { e.target.style.display = 'none'; };
</script>

<template>
    <section v-if="data?.classes.length || data?.finished?.length" id="classes" class="band"><div class="container-xl">
        <h2>{{ t('Classes', 'Madarasa') }}</h2><p class="lead">{{ t(`The Purpose Discovery Journey: ten weeks, ten classes. Take at least ${data.needed} and graduate with a certificate.`, `Safari ya Kugundua Kusudi: wiki kumi, madarasa kumi. Hudhuria angalau ${data.needed} uhitimu na upate cheti.`) }}</p>
        <article v-for="c in data.classes" :id="`class-${c.id}`" :key="c.id" class="klass mb-5" tabindex="-1">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><h3 class="h2 mb-1">{{ c.name }}</h3><div class="text-secondary">{{ [centre(c.centre_id), c.teacher && t('Teacher: ', 'Mwalimu: ') + c.teacher, (c.starts_on > today() ? t('starts ', 'linaanza ') : t('started ', 'lilianza ')) + date(c.starts_on), c.count && c.count + ' ' + t('students', 'wanafunzi')].filter(Boolean).join(' · ') }}</div></div>
                <button v-if="c.enrolling" class="btn btn-primary btn-lg" @click="join(c)">{{ t('Join this class', 'Jiunge na darasa hili') }}</button><span v-else class="badge b-plain">{{ t('Not taking new students', 'Halipokei wanafunzi wapya') }}</span></div>
            <div class="weeks"><div v-for="w in c.weeks" :key="w.week" class="card" :class="{ shut: !w.active && !w.ended, ended: w.ended }">
                <div class="shot"><img v-if="w.picture" :src="w.picture" alt="" loading="lazy" @error="hide"><span class="week-no">{{ t('Week', 'Wiki') }} {{ w.week }}</span><span v-if="w.ended" class="over">{{ t('Ended', 'Limemalizika') }}</span><span v-else-if="phase(w) === 'live'" class="over now">{{ t('On now', 'Linaendelea sasa') }}</span><span v-else-if="phase(w) === 'held'" class="over">{{ t('Held', 'Limefanyika') }}</span></div>
                <div class="card-body"><div :class="{ blur: !w.active && !w.ended }"><h4 class="h5 mb-1">{{ tr(w, 'title') }}</h4><div class="small text-secondary">{{ [w.verse, w.teacher && t('Teacher: ', 'Mwalimu: ') + w.teacher].filter(Boolean).join(' · ') }}</div></div>
                    <div class="small mt-1"><b v-if="w.ended">{{ t('This lesson ended. It was held on ', 'Somo hili limemalizika. Lilifanyika ') + date(w.held_on) }}</b><b v-else-if="phase(w) === 'live'">{{ t('Today', 'Leo') }}<template v-if="w.start_time">, {{ clock(w.start_time) }}</template></b><span v-else-if="phase(w) === 'held'">{{ t('Held on ', 'Lilifanyika ') + date(w.held_on) }}</span><b v-else>{{ t('Begins ', 'Litaanza ') + date(w.held_on) }}<template v-if="w.start_time">, {{ clock(w.start_time) }}</template></b></div>
                    <ul v-if="w.active && (w.has_notes || w.materials.length)" class="things"><li v-if="w.has_notes"><span>{{ t('Class notes', 'Maelezo ya somo') }}</span><button class="btn btn-sm btn-outline-primary" @click="ask('document', c)">{{ t('Read', 'Soma') }}</button></li><li v-for="m in w.materials" :key="m.id"><img v-if="m.picture" :src="m.picture" alt="" loading="lazy" @error="hide"><span>{{ m.title }} <small class="text-secondary">{{ KINDS[m.kind]() }}</small></span><button class="btn btn-sm btn-outline-primary" @click="ask(m.kind, c)">{{ act[m.kind]?.() ?? t('Open', 'Fungua') }}</button></li></ul></div></div></div>
            <p class="small text-secondary mt-2 mb-0 d-md-none">{{ t('Swipe left to see all the weeks.', 'Peleka kushoto uone wiki zote.') }}</p>
        </article>
        <div v-if="data.finished?.length"><h3 class="h4">{{ t('Classes that have ended', 'Madarasa yaliyomalizika') }}</h3><div v-for="c in data.finished" :key="c.id" class="list-row"><div><b>{{ c.name }}</b><div class="small text-secondary">{{ [centre(c.centre_id), c.teacher && t('Teacher: ', 'Mwalimu: ') + c.teacher, t('started ', 'lilianza ') + date(c.starts_on), c.count && c.count + ' ' + t('students', 'wanafunzi')].filter(Boolean).join(' · ') }}</div></div><span class="badge b-plain">{{ t('Ended', 'Limemalizika') }}</span></div></div></div></section>

    <section v-if="data?.library.length || data?.series?.length" id="library" class="band soft"><div class="container-xl"><h2>{{ t('Library', 'Maktaba') }}</h2><p class="lead">{{ t('Teaching in video, audio and documents.', 'Mafundisho kwa video, sauti na hati.') }}</p>
        <div v-if="data.series?.length" class="mb-4"><h3 class="h4">{{ t('Teaching series', 'Mfululizo wa masomo') }}</h3><div class="weeks"><div v-for="s in data.series" :key="s.id" class="card"><button class="shot" :aria-expanded="open === s.id" :aria-label="s.title" @click="open = open === s.id ? null : s.id"><img v-if="s.picture" :src="s.picture" alt="" loading="lazy" @error="hide"><span class="week-no">{{ t(s.parts === 1 ? '1 lesson' : `${s.parts} lessons`, `Masomo ${s.parts}`) }}</span></button><div class="card-body"><h4 class="h5 mb-1">{{ s.title }}</h4><p v-if="s.description" class="small words mb-2">{{ s.description }}</p><button class="btn btn-sm btn-outline-primary" @click="open = open === s.id ? null : s.id">{{ open === s.id ? t('Hide the lessons', 'Ficha masomo') : t('See the lessons', 'Tazama masomo') }}</button>
            <ul v-if="open === s.id" class="things"><li v-for="m in s.items" :key="m.id"><b>{{ m.part }}</b><span>{{ m.title }} <small class="text-secondary">{{ KINDS[m.kind]() }}</small></span><button class="btn btn-sm btn-outline-primary" @click="ask(m.kind)">{{ act[m.kind]?.() ?? t('Open', 'Fungua') }}</button></li></ul></div></div></div></div>
        <div class="weeks"><div v-for="m in data.library" :key="m.id" class="card"><button class="shot" :aria-label="`${act[m.kind]?.() ?? t('Open', 'Fungua')} ${m.title}`" @click="ask(m.kind)"><img v-if="m.picture" :src="m.picture" alt="" loading="lazy" @error="hide"><svg v-if="m.kind === 'video'" viewBox="0 0 68 68" aria-hidden="true"><circle cx="34" cy="34" r="33" fill="#142E36" fill-opacity=".85" /><path d="M27 20l23 14-23 14z" fill="#E9B44C" /></svg><span v-else-if="!m.picture" class="kind">{{ KINDS[m.kind]() }}</span></button><div class="card-body"><h3 class="h5 mb-1">{{ m.title }}</h3><div class="small text-secondary mb-2">{{ KINDS[m.kind]() }} · {{ date(m.date) }}</div><p v-if="m.description" class="small words mb-2">{{ m.description }}</p><button class="btn btn-sm btn-outline-primary" @click="ask(m.kind)">{{ act[m.kind]?.() ?? t('Open', 'Fungua') }}</button></div></div></div></div></section>

    <AppModal v-if="gate" :title="me ? t('Almost there', 'Bado kidogo') : t('Register first', 'Jisajili kwanza')" @close="gate = null">
        <template v-if="me"><p class="mb-0">{{ t('Your membership is waiting for approval. After that, the classes and all materials open for you.', 'Uanachama wako unasubiri kuidhinishwa. Kisha madarasa na vifaa vyote vitafunguka kwako.') }}</p></template>
        <template v-else><p class="fs-5">{{ reason }}</p><p class="text-secondary">{{ t('It is free and takes two minutes. An administrator then approves you.', 'Ni bure na inachukua dakika mbili. Kisha msimamizi atakuidhinisha.') }}<template v-if="gate.c?.enrolling">{{ ' ' + t(`You will be added to “${gate.c.name}” automatically.`, `Utaingizwa kwenye "${gate.c.name}" moja kwa moja.`) }}</template></p>
            <div class="d-flex flex-wrap gap-2"><RouterLink class="btn btn-primary" :to="{ name: 'register', query: gate.c?.enrolling ? { class: gate.c.id } : {} }">{{ t('Register as a member', 'Jisajili uwe mwanachama') }}</RouterLink><RouterLink class="btn btn-outline-primary" to="/login">{{ t('I am already a member', 'Tayari ni mwanachama') }}</RouterLink></div></template></AppModal>
</template>

<style scoped>
.klass { outline: 0; scroll-margin-top: 150px; border-radius: .6rem; transition: box-shadow .4s; } .klass.found { box-shadow: 0 0 0 10px var(--bs-body-bg, #f4f1e6), 0 0 0 14px var(--k-gold); }
.band { padding: clamp(36px, 5vw, 72px) 0; } .band h2 { font-size: clamp(32px, 4vw, 46px); } .soft { background: var(--c-soft); } .lead { max-width: 44em; margin-bottom: 1.5rem; }
.weeks { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr)); gap: 1rem; } .card { overflow: hidden; }
.shot { position: relative; display: block; width: 100%; aspect-ratio: 16 / 9; border: 0; padding: 0; background: linear-gradient(135deg, #1C3D47, #1F6B61); overflow: hidden; } .shot img { width: 100%; height: 100%; object-fit: cover; } .shot svg { position: absolute; inset: 0; margin: auto; width: 60px; } .kind { color: var(--k-cream); font-size: 1.5rem; font-weight: 900; }
.week-no { position: absolute; left: .7rem; bottom: .7rem; background: var(--k-gold); color: var(--k-ink); font-weight: 900; border-radius: .4rem; padding: .1rem .6rem; } .over { position: absolute; right: .7rem; top: .7rem; background: var(--k-deep); color: #fff; font-weight: 800; border-radius: .4rem; padding: .1rem .6rem; } .over.now { background: var(--k-act); } .ended .shot img { filter: grayscale(1); opacity: .6; } .ended .week-no { background: var(--c-soft); } .shut .shot img { filter: blur(5px); } .shut .week-no { background: var(--c-soft); }
.blur { filter: blur(1.1px); opacity: .65; } .things { list-style: none; padding: 0; margin: .75rem 0 0; } .things li { display: flex; align-items: center; gap: .6rem; padding: .5rem 0; border-top: 1px solid var(--bs-border-color); } .things span { flex: 1; min-width: 0; overflow-wrap: anywhere; } .things img { width: 64px; height: 36px; object-fit: cover; border-radius: .3rem; }
@media (max-width: 767px) { .weeks { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; margin: 0 -12px; padding: 0 12px 12px; } .weeks > .card { flex: 0 0 80%; scroll-snap-align: center; } }
</style>

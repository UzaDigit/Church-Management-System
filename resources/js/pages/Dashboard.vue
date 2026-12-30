<script setup>
import { computed, ref } from 'vue';
import { can, department, me, serverNow, store } from '../store';
import { MENU_ICONS as M } from '../menuIcons';
import Icon from '../components/Icon.vue';
import NextEvent from '../components/NextEvent.vue';
import ToDo from '../components/ToDo.vue';
import { money, named, t, today, tr } from '../i18n';
import { src } from '../source';
import { rule } from '../labels';
import AbsenceBox from '../components/AbsenceBox.vue';
import FirstSteps from '../components/FirstSteps.vue';
import KpiBox from '../components/KpiBox.vue';
import { answer } from '../about';
import Announcements from '../components/Announcements.vue';
import Certificate from '../components/Certificate.vue';
import ContributionForm from '../components/ContributionForm.vue';
// Nothing yet, or a year since the member last looked at them (age group, work and family change).
const missing = computed(() => Object.entries(store.state.public.about).some(([k, q]) => (q.place ? k !== 'street' : q.need && !q.off && !q.apart) && !answer(k, me.value.about)));
const ask = computed(() => missing.value || Date.now() - new Date(me.value.about.on) > 365 * 864e5);
const giving = ref(false); const away = ref(false);
const cert = ref(null);
const total = computed(() => store.state.my_contributions.filter((c) => c.status === 'confirmed').reduce((s, c) => s + c.amount, 0));
const hour = Number(new Date(serverNow()).toLocaleTimeString('en-GB', { timeZone: 'Africa/Dar_es_Salaam', hour: '2-digit' }).slice(0, 2));
const hello = hour < 12 ? t('Good morning', 'Habari za asubuhi') : hour < 16 ? t('Good afternoon', 'Habari za mchana') : t('Good evening', 'Habari za jioni');
const walk = computed(() => store.state.walk);
const TILES = [['activities', t('Calendar', 'Kalenda')], ['prayer', t('Ask for prayer', 'Omba maombi')], ['testimonies', t('Share a testimony', 'Toa ushuhuda'), { new: 1 }], ['home-groups', t('My group', 'Kikundi changu')]];
// The ten weeks of the journey are counted on the member; the other classes each by themselves. What is finished comes last.
const row = (id, name, n, total, needed, graduated, passed) => ({ id, name, n, total, graduated, words: graduated ? t('You have graduated ✓', 'Umehitimu ✓') : n < needed ? t(`${n} of ${total} lessons. ${needed - n} more to graduate`, `Masomo ${n} kati ya ${total}. Bado ${needed - n} ili uhitimu`) : passed ? t('Lessons and test done', 'Masomo na jaribio yamekamilika') : t(`${n} of ${total} lessons. The test is left`, `Masomo ${n} kati ya ${total}. Limebaki jaribio`) });
const classes = computed(() => [...store.state.my_classes.map((c) => row(c.id, named(c), c.weeks.length, c.lessons, c.needed, !!c.graduated_on, c.passed)), row(null, t('Purpose Discovery Journey', 'Safari ya Kugundua Kusudi'), Math.min(10, me.value.weeks_completed), 10, rule('graduate_weeks'), !!me.value.completed_on, false)].sort((a, b) => a.graduated - b.graduated));
const certificates = computed(() => [store.state.my_certificate, ...store.state.my_classes.map((c) => c.certificate)].filter(Boolean));
</script>

<template>
    <div class="home">
        <h1>{{ hello }}, {{ me.name.split(' ')[0] }}</h1>
        <div class="first"><NextEvent /><FirstSteps :details="!missing" /><ToDo /><RouterLink v-if="me.about?.saved !== 'yes'" class="journey" :to="{ name: 'journey' }"><span aria-hidden="true">🧭</span><div><b>{{ t('Short journey of salvation', 'Safari Fupi ya Wokovu') }}</b><small>{{ t('Four short stops, five minutes. Everyone is welcome', 'Vituo vinne vifupi, dakika tano. Kila mtu anakaribishwa') }}</small></div></RouterLink></div>
        <nav class="tiles" :aria-label="t('Quick buttons', 'Vitufe vya haraka')"><button type="button" @click="giving = true"><Icon :svg="M['my-contributions']" :size="26" />{{ t('Contribute', 'Changia') }}</button><button type="button" @click="away = true"><Icon :svg="M.absences" :size="26" />{{ t('I will not attend', 'Sitahudhuria') }}</button><RouterLink v-for="[to, label, query] in TILES" :key="to" :to="{ name: to, query }"><Icon :svg="M[to]" :size="26" />{{ label }}</RouterLink></nav>
        <div class="rest">
            <section class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('My classes', 'Madarasa yangu') }}</h2><RouterLink v-for="c in classes" :key="c.id" class="class" :to="{ name: 'classes', query: c.id ? { class: c.id } : {} }"><span class="flex-grow-1"><b>{{ c.name }}</b><span class="track" role="img" :aria-label="t(`${c.n} of ${c.total} lessons`, `Masomo ${c.n} kati ya ${c.total}`)"><i :style="{ width: `${(c.n / c.total) * 100}%` }"></i></span><small>{{ c.words }}</small></span><i class="arrow" aria-hidden="true">›</i></RouterLink>
                <div v-if="certificates.length" class="d-flex flex-wrap gap-2 mt-2"><button v-for="(x, n) in certificates" :key="n" type="button" class="btn btn-sm btn-gold" @click="cert = x">{{ certificates.length > 1 ? `${t('Certificate', 'Cheti')}: ${x.title ?? n + 1}` : t('My certificate', 'Cheti changu') }}</button></div><RouterLink class="btn btn-sm btn-outline-primary mt-3" :to="{ name: 'classes' }">{{ t('All the classes', 'Madarasa yote') }}</RouterLink></div></section>
            <section v-if="walk?.mentor || walk?.disciples.length" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('One-to-one discipleship', 'Ulezi wa kiroho') }}</h2><RouterLink v-if="walk.mentor" class="class" :to="{ name: 'discipleship' }"><span class="flex-grow-1"><b>{{ t('My mentor: ', 'Mlezi wangu: ') }}{{ walk.mentor }}</b><small>{{ t('Meetings and prayer points', 'Mikutano na mambo ya kuombea') }}</small></span><i class="arrow" aria-hidden="true">›</i></RouterLink><RouterLink v-if="walk.disciples.length > 2" class="class" :to="{ name: 'discipleship' }"><span class="flex-grow-1"><b>{{ t(`I disciple ${walk.disciples.length} people`, `Ninawalea watu ${walk.disciples.length}`) }}</b><small>{{ t('Record a meeting, see the next step', 'Rekodi mkutano, ona hatua inayofuata') }}</small></span><i class="arrow" aria-hidden="true">›</i></RouterLink><RouterLink v-for="x in walk.disciples.length > 2 ? [] : walk.disciples" :key="x.id" class="class" :to="{ name: 'discipleship', query: { record: x.id } }"><span class="flex-grow-1"><b>{{ t('I disciple ', 'Ninamlea ') }}{{ x.name }}</b><small>{{ t('Record a meeting', 'Rekodi mkutano') }}</small></span><i class="arrow" aria-hidden="true">›</i></RouterLink></div></section>
            <Announcements v-if="store.state.announcements.length || can.announce" :can-post="can.announce" />
            <section><h2 class="h5">{{ t('My record', 'Rekodi yangu') }}</h2><div class="kpis"><KpiBox :value="money(total)" :label="t('Your confirmed contributions', 'Michango yako iliyothibitishwa')" :src="src('my_gifts', {}, '2000-01-01', today())" /><KpiBox :value="store.state.my_attendance" :label="t('Sessions attended', 'Vipindi ulivyohudhuria')" :src="src('my_visits', { all: '1' }, '2000-01-01', today())" /></div><p v-if="me.department_id" class="mt-2 mb-0">{{ t('Your department: ', 'Idara yako: ') }}<b>{{ tr(department(me.department_id)) }}</b></p></section>
            <RouterLink v-if="me.about?.saved === 'yes'" class="journey" :to="{ name: 'journey' }"><span aria-hidden="true">🧭</span><div><b>{{ t('Short journey of salvation', 'Safari Fupi ya Wokovu') }}</b><small>{{ t('Go back to the foundation: four short stops, five minutes', 'Rudi kwenye msingi: vituo vinne vifupi, dakika tano') }}</small></div></RouterLink>
            <div v-if="ask && !missing" class="card tell"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2"><b>{{ t('Are your details still right?', 'Je, taarifa zako bado ni sahihi?') }}</b><RouterLink class="btn btn-dark" :to="{ name: 'profile', hash: '#about' }">{{ t('Check them', 'Zikague') }}</RouterLink></div></div>
        </div>
        <AbsenceBox v-if="away" @close="away = false" />
        <Certificate v-if="cert" :item="cert" @close="cert = null" />
        <ContributionForm v-if="giving" @close="giving = false" />
    </div>
</template>

<style scoped>
.home { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem; } h1 { margin: 0; } .first, .rest { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem; align-content: start; }
.tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .6rem; } .tiles > * { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .5rem; min-height: 96px; padding: .7rem .35rem; border: 1px solid var(--c-line); border-radius: .9rem; background: var(--c-card); color: inherit; font: inherit; font-weight: 700; font-size: .95rem; line-height: 1.15; text-align: center; text-decoration: none; overflow-wrap: anywhere; } .tiles .icon { color: var(--t-act); } .tiles > *:hover, .tiles > *:focus-visible { border-color: var(--t-act); background: var(--c-soft); }
.class { display: flex; align-items: center; gap: .8rem; min-height: 60px; padding: .7rem 0; color: inherit; text-decoration: none; line-height: 1.3; } .class + .class { border-top: 1px solid var(--bs-border-color); } .class b, .class small { display: block; } .class small { color: var(--t-dim); } .arrow { font-style: normal; font-size: 1.5rem; color: var(--t-act); } .track { display: block; height: 9px; margin: .4rem 0 .35rem; border-radius: 9px; background: var(--c-soft); overflow: hidden; } .track i { display: block; height: 100%; background: var(--k-gold); }
.journey { display: flex; align-items: center; gap: 1rem; padding: .9rem 1.1rem; border-radius: .9rem; border: 1px solid var(--k-gold); background: var(--c-note); color: inherit; text-decoration: none; } .journey > span { font-size: 2rem; } .journey div { display: grid; } .journey b { font-size: 1.1rem; } .tell { background: var(--c-note); }
@media (min-width: 992px) { .home { grid-template-columns: minmax(0, 6fr) minmax(0, 5fr); gap: 1.5rem; align-items: start; } h1, .tiles { grid-column: 1 / -1; } .tiles { grid-template-columns: repeat(6, minmax(0, 1fr)); order: 1; } .first, .rest { order: 2; } }
</style>

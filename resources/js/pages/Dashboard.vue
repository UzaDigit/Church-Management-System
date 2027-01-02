<script setup>
import { computed, ref } from 'vue';
import { can, department, me, store } from '../store';
import { called, hello } from '../hello';
import { MENU_ICONS as M } from '../menuIcons';
import Icon from '../components/Icon.vue';
import NextEvent from '../components/NextEvent.vue';
import LeadTiles from '../components/LeadTiles.vue';
import { useMenu } from '../menu';
import ToDo from '../components/ToDo.vue';
import { date, money, named, t, today, tr } from '../i18n';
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
const posts = computed(() => can.value.announce || (can.value.department && !!me.value.department_id)); const news = ref(null);
// A leader finds the buttons of that work here too. The administrator has them on Overview.
const { groups } = useMenu(); const leads = computed(() => !can.value.admin && (can.value.teaches || can.value.guides || groups.value.some((g) => g.lead)));
const giving = ref(false); const away = ref(false);
const cert = ref(null);
const total = computed(() => store.state.my_contributions.filter((c) => c.status === 'confirmed').reduce((s, c) => s + c.amount, 0));
const walk = computed(() => store.state.walk);
const TILES = computed(() => [['activities', t('Calendar', 'Kalenda')], ['prayer', t('Ask for prayer', 'Omba maombi')], ['testimonies', t('Share a testimony', 'Toa ushuhuda'), { new: 1 }], ['home-groups', t('My group', 'Kikundi changu')]]);
// The ten weeks of the journey are counted on the member; the other classes each by themselves. What is finished comes last.
const row = (id, name, n, total, needed, graduated, passed) => ({ id, name, n, total, graduated, words: graduated ? t('You have graduated ✓', 'Umehitimu ✓') : n < needed ? t(`${n} of ${total} lessons. ${needed - n} more to graduate`, `Masomo ${n} kati ya ${total}. Bado ${needed - n} ili uhitimu`) : passed ? t('Lessons and test done', 'Masomo na jaribio yamekamilika') : t(`${n} of ${total} lessons. The test is left`, `Masomo ${n} kati ya ${total}. Limebaki jaribio`) });
// The classes this person teaches come first. Whoever teaches the journey is not asked to graduate from it, unless they have begun it.
const teaching = computed(() => store.state.my_teaching); const leadsJourney = computed(() => !me.value.weeks_completed && !me.value.completed_on && teaching.value.some((c) => c.kind === 'journey' && c.main));
const about = (c) => [c.starts_on ? (c.starts_on > today() ? t(`Starts ${date(c.starts_on)}`, `Linaanza ${date(c.starts_on)}`) : t(`Started ${date(c.starts_on)}`, `Lilianza ${date(c.starts_on)}`)) : t('No dates yet', 'Bado halina tarehe'), c.students === 1 ? t('1 student', 'mwanafunzi 1') : t(`${c.students} students`, `wanafunzi ${c.students}`), c.main ? '' : t('some lessons', 'baadhi ya masomo')].filter(Boolean).join(', ');
const classes = computed(() => [...store.state.my_classes.map((c) => row(c.id, named(c), c.weeks.length, c.lessons, c.needed, !!c.graduated_on, c.passed)), ...(leadsJourney.value ? [] : [row(null, t('Purpose Discovery Journey', 'Safari ya Kugundua Kusudi'), Math.min(10, me.value.weeks_completed), 10, rule('graduate_weeks'), !!me.value.completed_on, false)])].sort((a, b) => a.graduated - b.graduated));
const certificates = computed(() => [store.state.my_certificate, ...store.state.my_classes.map((c) => c.certificate)].filter(Boolean));
</script>

<template>
    <div class="home">
        <h1>{{ hello() }}, {{ called(me.name) }}</h1>
        <section v-if="leads" class="lead-part"><h2 class="h5">{{ t('My work as a leader', 'Kazi zangu za uongozi') }}</h2><LeadTiles @announce="news.start()" /></section>
        <div class="first"><NextEvent /><FirstSteps :details="!missing" /><ToDo /><RouterLink v-if="me.about?.saved !== 'yes'" class="journey" :to="{ name: 'journey' }"><span aria-hidden="true">🧭</span><div><b>{{ t('Short journey of salvation', 'Safari Fupi ya Wokovu') }}</b><small>{{ t('Four short stops, five minutes. Everyone is welcome', 'Vituo vinne vifupi, dakika tano. Kila mtu anakaribishwa') }}</small></div></RouterLink></div>
        <h2 v-if="leads" class="h5 mine">{{ t('For myself', 'Mambo yangu') }}</h2>
        <nav class="tiles" :aria-label="t('Quick buttons', 'Vitufe vya haraka')"><button type="button" @click="giving = true"><Icon :svg="M['my-contributions']" :size="21" />{{ t('Contribute', 'Changia') }}</button><button type="button" @click="away = true"><Icon :svg="M.absences" :size="21" />{{ t('I will not attend', 'Sitahudhuria') }}</button><RouterLink v-for="[to, label, query] in TILES" :key="to" :to="{ name: to, query }"><Icon :svg="M[to]" :size="21" />{{ label }}</RouterLink></nav>
        <div class="rest">
            <section class="card"><div class="card-body"><template v-if="teaching.length"><h2 class="card-title mb-1">{{ t('Classes I teach', 'Madarasa ninayofundisha') }}</h2><RouterLink v-for="c in teaching" :key="c.id" class="class" :to="{ name: 'classes', query: { class: c.id } }"><span class="flex-grow-1"><b>{{ named(c) }}</b><small>{{ about(c) }}</small></span><i class="arrow" aria-hidden="true">›</i></RouterLink></template>
                <h2 v-if="classes.length" class="card-title mb-1" :class="{ 'mt-4': teaching.length }">{{ teaching.length ? t('Classes I attend', 'Madarasa ninayosoma') : t('My classes', 'Madarasa yangu') }}</h2><RouterLink v-for="c in classes" :key="c.id" class="class" :to="{ name: 'classes', query: { class: c.id ?? 'journey' } }"><span class="flex-grow-1"><b>{{ c.name }}</b><span class="track" role="img" :aria-label="t(`${c.n} of ${c.total} lessons`, `Masomo ${c.n} kati ya ${c.total}`)"><i :style="{ width: `${(c.n / c.total) * 100}%` }"></i></span><small>{{ c.words }}</small></span><i class="arrow" aria-hidden="true">›</i></RouterLink>
                <div v-if="certificates.length" class="d-flex flex-wrap gap-2 mt-2"><button v-for="(x, n) in certificates" :key="n" type="button" class="btn btn-sm btn-gold" @click="cert = x">{{ certificates.length > 1 ? `${t('Certificate', 'Cheti')}: ${x.title ?? n + 1}` : t('My certificate', 'Cheti changu') }}</button></div><RouterLink class="btn btn-sm btn-outline-primary mt-3" :to="{ name: 'classes' }">{{ t('All the classes', 'Madarasa yote') }}</RouterLink></div></section>
            <section v-if="walk?.mentor || walk?.disciples.length" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('One-to-one discipleship', 'Ulezi wa kiroho') }}</h2><RouterLink v-if="walk.mentor" class="class" :to="{ name: 'discipleship' }"><span class="flex-grow-1"><b>{{ t('My mentor: ', 'Mlezi wangu: ') }}{{ walk.mentor }}</b><small>{{ t('Meetings and prayer points', 'Mikutano na mambo ya kuombea') }}</small></span><i class="arrow" aria-hidden="true">›</i></RouterLink><RouterLink v-if="walk.disciples.length > 2" class="class" :to="{ name: 'discipleship' }"><span class="flex-grow-1"><b>{{ t(`I disciple ${walk.disciples.length} people`, `Ninawalea watu ${walk.disciples.length}`) }}</b><small>{{ t('Record a meeting, see the next step', 'Rekodi mkutano, ona hatua inayofuata') }}</small></span><i class="arrow" aria-hidden="true">›</i></RouterLink><RouterLink v-for="x in walk.disciples.length > 2 ? [] : walk.disciples" :key="x.id" class="class" :to="{ name: 'discipleship', query: { record: x.id } }"><span class="flex-grow-1"><b>{{ t('I disciple ', 'Ninamlea ') }}{{ x.name }}</b><small>{{ t('Record a meeting', 'Rekodi mkutano') }}</small></span><i class="arrow" aria-hidden="true">›</i></RouterLink></div></section>
            <Announcements v-if="store.state.announcements.length || posts" ref="news" :can-post="posts" />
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
.rest .kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.mine { margin: 0 0 -.6rem; }
.home { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem; } h1 { margin: 0; } .first, .rest { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem; align-content: start; }
.class { display: flex; align-items: center; gap: .8rem; min-height: 60px; padding: .7rem 0; color: inherit; text-decoration: none; line-height: 1.3; } .class + .class { border-top: 1px solid var(--bs-border-color); } .class b, .class small { display: block; } .class small { color: var(--t-dim); } .arrow { font-style: normal; font-size: 1.5rem; color: var(--t-act); } .track { display: block; height: 9px; margin: .4rem 0 .35rem; border-radius: 9px; background: var(--c-soft); overflow: hidden; } .track i { display: block; height: 100%; background: var(--k-gold); }
.journey { display: flex; align-items: center; gap: 1rem; padding: .9rem 1.1rem; border-radius: .9rem; border: 1px solid var(--k-gold); background: var(--c-note); color: inherit; text-decoration: none; } .journey > span { font-size: 1.5rem; } .journey div { display: grid; } .journey b { font-size: 1.1rem; } .tell { background: var(--c-note); }
@media (min-width: 992px) { .home { grid-template-columns: minmax(0, 6fr) minmax(0, 5fr); gap: 1.5rem; align-items: start; } h1, .tiles, .lead-part, .mine { grid-column: 1 / -1; } .tiles, .lead-part, .mine { order: 1; } .first, .rest { order: 2; } }
</style>

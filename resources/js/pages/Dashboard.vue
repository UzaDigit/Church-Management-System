<script setup>
import { computed, ref } from 'vue';
import { can, department, me, store } from '../store';
import { money, named, t, today, tr } from '../i18n';
import { src } from '../source';
import { rule } from '../labels';
import ClassSteps from '../components/ClassSteps.vue';
import AbsenceBox from '../components/AbsenceBox.vue';
import FirstSteps from '../components/FirstSteps.vue';
import KpiBox from '../components/KpiBox.vue';
import { answer } from '../about';
import ActivityRow from '../components/ActivityRow.vue';
import Announcements from '../components/Announcements.vue';
import Certificate from '../components/Certificate.vue';
import ContributionForm from '../components/ContributionForm.vue';
// Nothing yet, or a year since the member last looked at them (age group, work and family change).
const missing = computed(() => Object.entries(store.state.public.about).some(([k, q]) => (q.place ? k !== 'street' : q.need && !q.off && !q.apart) && !answer(k, me.value.about)));
const ask = computed(() => missing.value || Date.now() - new Date(me.value.about.on) > 365 * 864e5);
const giving = ref(false); const away = ref(false);
const cert = ref(null);
const total = computed(() => store.state.my_contributions.filter((c) => c.status === 'confirmed').reduce((s, c) => s + c.amount, 0));
const next = computed(() => store.state.activities.filter((a) => a.upcoming).slice(0, 3));
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Welcome', 'Karibu') }}, {{ me.name }}</h1><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" @click="giving = true">{{ t('Contribute', 'Changia') }}</button><button type="button" class="btn btn-outline-primary" @click="away = true">{{ t('I will not attend', 'Sitahudhuria') }}</button><AbsenceBox v-if="away" @close="away = false" /><RouterLink class="btn btn-outline-primary" :to="{ name: 'testimonies', query: { new: 1 } }">{{ t('Share a testimony', 'Toa ushuhuda') }}</RouterLink></div></div>
        <FirstSteps :details="!missing" />
        <div v-if="ask && !missing" class="card tell"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2"><div><b>{{ t('Are your details still right?', 'Je, taarifa zako bado ni sahihi?') }}</b><div>{{ t('Two minutes, and KDTC can serve you better.', 'Dakika mbili tu, ili KDTC ikuhudumie vizuri zaidi.') }}</div></div><RouterLink class="btn btn-dark" :to="{ name: 'profile', hash: '#about' }">{{ t('Fill in', 'Jaza sasa') }}</RouterLink></div></div>
        <RouterLink class="journey" :to="{ name: 'journey' }"><span aria-hidden="true">🧭</span><div><b>{{ t('Short journey of salvation', 'Safari Fupi ya Wokovu') }}</b><small>{{ me.about?.saved === 'yes' ? t('Go back to the foundation: four short stops, five minutes', 'Rudi kwenye msingi: vituo vinne vifupi, dakika tano') : t('Four short stops, five minutes. Everyone is welcome', 'Vituo vinne vifupi, dakika tano. Kila mtu anakaribishwa') }}</small></div></RouterLink>
        <div v-if="store.state.my_tests?.length" class="card"><div class="card-body"><h2 class="card-title mb-2">{{ t('A test is waiting for you', 'Una jaribio la kufanya') }}</h2><div v-for="x in store.state.my_tests" :key="x.id" class="list-row"><div><b>{{ named(x) }}</b><div class="small text-secondary">{{ x.pre ? t('Pre-Test, taken once', 'Jaribio la awali, mara moja') : t('Test after the class', 'Jaribio la baada ya darasa') }}</div></div><RouterLink class="btn btn-sm btn-primary" :to="{ name: x.pre ? 'class-pretest' : 'class-test', params: { id: x.id } }">{{ x.pre ? t('Take this Pre-Test', 'Fanya Jaribio la Awali') : t('Take the test', 'Fanya jaribio') }}</RouterLink></div></div></div>
        <div v-if="store.state.walk?.mentor || store.state.walk?.disciples.length" class="card"><div class="card-body"><h2 class="card-title mb-2">{{ t('One-to-one discipleship', 'Ulezi wa kiroho') }}</h2><div v-if="store.state.walk.mentor" class="list-row"><div>{{ t('My mentor: ', 'Mlezi wangu: ') }}<b>{{ store.state.walk.mentor }}</b></div><RouterLink class="btn btn-sm btn-outline-primary" :to="{ name: 'discipleship' }">{{ t('Meetings and prayer points', 'Mikutano na mambo ya kuombea') }}</RouterLink></div><div v-if="store.state.walk.disciples.length > 2" class="list-row"><div>{{ t('I disciple ', 'Ninawalea watu ') }}<b>{{ store.state.walk.disciples.length }}</b>{{ t(' people', '') }}</div><RouterLink class="btn btn-sm btn-primary" :to="{ name: 'discipleship' }">{{ t('Open the list', 'Fungua orodha') }}</RouterLink></div><div v-for="x in store.state.walk.disciples.length > 2 ? [] : store.state.walk.disciples" :key="x.id" class="list-row"><div>{{ t('I disciple ', 'Ninamlea ') }}<b>{{ x.name }}</b></div><RouterLink class="btn btn-sm btn-primary" :to="{ name: 'discipleship', query: { record: x.id } }">{{ t('Record a meeting', 'Rekodi mkutano') }}</RouterLink></div></div></div>
        <div class="kpis"><KpiBox :value="money(total)" :label="t('Your confirmed contributions', 'Michango yako iliyothibitishwa')" :src="src('my_gifts', {}, '2000-01-01', today())" /><KpiBox :value="store.state.my_attendance" :label="t('Sessions attended', 'Vipindi ulivyohudhuria')" :src="src('my_visits', { all: '1' }, '2000-01-01', today())" /><div><b>{{ me.department_id ? tr(department(me.department_id)) : '–' }}</b><span>{{ t('Your department', 'Idara yako') }}</span></div></div>
        <div class="row g-4">
            <div class="col-xl-6"><div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Coming up', 'Yanayokuja') }}</h2><ActivityRow v-for="a in next" :key="a.id" :activity="a" /><p v-if="!next.length" class="text-secondary mb-0">{{ t('Nothing planned yet.', 'Bado hakuna kilichopangwa.') }}</p><RouterLink class="btn btn-sm btn-outline-primary mt-2" :to="{ name: 'activities' }">{{ t('Open the calendar', 'Fungua kalenda') }}</RouterLink></div></div></div>
            <div class="col-xl-6 d-grid gap-4 align-content-start">
                <div class="card"><div class="card-body"><h2 class="card-title mb-3">{{ t('Purpose Discovery Journey', 'Safari ya Kugundua Kusudi') }}</h2><div class="weeks"><span v-for="n in 10" :key="n" :class="{ done: n <= me.weeks_completed }">{{ n }}</span></div><RouterLink v-if="!me.completed_on" class="btn btn-sm btn-outline-primary mt-3" :to="{ name: 'classes' }">{{ t('Open classes', 'Fungua madarasa') }}</RouterLink><button v-if="store.state.my_certificate" class="btn btn-sm btn-gold mt-3" @click="cert = store.state.my_certificate">{{ t('My certificate', 'Cheti changu') }}</button><p class="text-secondary mt-2 mb-0">{{ me.completed_on ? t('You have graduated.', 'Umehitimu.') : t(`${me.weeks_completed} classes taken. At least ${rule('graduate_weeks')} are needed to graduate, and the test must be passed.`, `Umehudhuria madarasa ${me.weeks_completed}. Yanahitajika angalau ${rule('graduate_weeks')} na kufaulu jaribio ili uhitimu.`) }}</p></div></div>
                <div v-for="c in store.state.my_classes" :key="c.id" class="card"><div class="card-body"><h2 class="card-title mb-3"><RouterLink :to="{ name: 'classes', query: { class: c.id } }">{{ named(c) }}</RouterLink></h2><ClassSteps :total="c.lessons" :taken="c.weeks" :needed="c.needed" :graduated="c.graduated_on" :passed="c.passed" /><button v-if="c.certificate" class="btn btn-sm btn-gold mt-3" @click="cert = c.certificate">{{ t('My certificate', 'Cheti changu') }}</button></div></div>
                <Announcements :can-post="can.announce" />
            </div>
        </div>
        <Certificate v-if="cert" :item="cert" @close="cert = null" />
        <ContributionForm v-if="giving" @close="giving = false" />
    </div>
</template>

<style scoped>.journey { display: flex; align-items: center; gap: 1rem; padding: .9rem 1.1rem; border-radius: .9rem; border: 1px solid var(--k-gold); background: var(--c-note); color: inherit; text-decoration: none; } .journey > span { font-size: 2rem; } .journey div { display: grid; } .journey b { font-size: 1.1rem; } 
.tell { background: var(--c-note); }
.weeks { display: grid; grid-template-columns: repeat(10, 1fr); gap: 4px; } .weeks span { text-align: center; padding: .5rem 0; border-radius: 5px; background: var(--c-soft); font-weight: 800; } .weeks .done { background: var(--k-gold); color: var(--k-ink); }
</style>

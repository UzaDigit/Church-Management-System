<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue';
import '../../css/motion.css';
import { startMotion } from '../motion';
import { me, store, usePage } from '../store';
import Icon from '../components/Icon.vue';
import { money, t, tr } from '../i18n';
import LangSwitch from '../components/LangSwitch.vue';
import ThemeSwitch from '../components/ThemeSwitch.vue';
import TentScene from '../components/TentScene.vue';
import ShareJourney from '../components/ShareJourney.vue';
import InstallApp from '../components/InstallApp.vue';
import SiteFooter from '../components/SiteFooter.vue';
import SiteNav from '../components/SiteNav.vue';
import PublicServices from '../components/PublicServices.vue';
import PublicTestimonies from '../components/PublicTestimonies.vue';
import PublicLeaders from '../components/PublicLeaders.vue';
import PublicPartners from '../components/PublicPartners.vue';
import PublicProgrammes from '../components/PublicProgrammes.vue';
import PublicGallery from '../components/gallery/PublicGallery.vue';
import PublicNumbers from '../components/PublicNumbers.vue';
import PublicClasses from '../components/PublicClasses.vue';
const page = computed(() => store.state.public);
const percent = computed(() => Math.min(100, (page.value.campaign.raised / page.value.campaign.goal) * 100));
let stop; onMounted(() => { stop = startMotion(); }); onBeforeUnmount(() => stop?.());
// The three ways of working, from the About page.
const info = usePage('public/info', {}); const pillars = computed(() => (info.data.info?.approach ?? []).slice(0, 3));
const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1);
</script>

<template>
    <header class="site-top sticky-top"><div class="container-xl d-flex align-items-center gap-2 gap-sm-3 py-2">
        <img src="/logo.png" alt="KDTC" width="48" height="48"><b class="site-name">Kingdom Discipleship Training Centre</b>
        <ThemeSwitch /><LangSwitch /><RouterLink class="btn btn-sm btn-gold rounded-pill px-3" :to="me ? '/app' : '/login'">{{ me ? t('My account', 'Akaunti') : t('Log in', 'Ingia') }}</RouterLink>
    </div><SiteNav /></header>

    <section class="hero"><div class="container-xl hero-in"><div class="hero-text">
        <h1><template v-for="(w, i) in t(page.front.title.en, page.front.title.sw).split(' ')" :key="i"><span :style="{ '--w': i }">{{ w }}</span>{{ ' ' }}</template></h1>
        <p class="after">{{ t(page.front.intro.en, page.front.intro.sw) }}</p>
        <div class="after d-flex flex-wrap gap-2">
            <RouterLink class="btn btn-gold" to="/register">{{ t('Become a member', 'Jiunge uwe mwanachama') }}</RouterLink>
            <RouterLink class="btn btn-outline-light" to="/safari">🧭 {{ t('Short journey of salvation', 'Safari Fupi ya Wokovu') }}</RouterLink>
            <InstallApp v-slot="{ install }"><button class="btn btn-outline-light" @click="install">{{ t('Install the app', 'Weka app kwenye simu') }}</button></InstallApp>
        </div>
    </div></div><TentScene class="hero-art" /></section>

    <section id="safari" class="band"><div class="container-xl"><div class="course"><span aria-hidden="true">🧭</span><div><h2 class="mb-1">{{ t('A short journey of salvation', 'Safari Fupi ya Wokovu') }}</h2><p class="mb-0">{{ t('Four short stops, five minutes. For anyone: with faith, with questions, or just looking. You do not need to register.', 'Vituo vinne vifupi, dakika tano. Kwa yeyote: mwenye imani, mwenye maswali, au anayeangalia tu. Huhitaji kujisajili.') }}</p></div><p class="d-flex flex-wrap gap-2 mb-0"><RouterLink class="btn btn-gold" to="/safari">{{ t('Begin', 'Anza safari') }}</RouterLink><ShareJourney plain /></p></div></div></section>

    <section id="who" class="band who"><div class="container-xl"><div class="intro"><img class="art" src="/art/journey.svg" alt="" width="1000" height="760"><div><h2>{{ t('Who we are', 'Sisi ni nani') }}</h2><p class="words">{{ t(page.front.about.en, page.front.about.sw) }}</p><RouterLink class="btn btn-primary" to="/about">{{ t('Read our story', 'Soma hadithi yetu') }}</RouterLink></div></div>
        <ul v-if="pillars.length" class="pillars"><li v-for="(x, i) in pillars" :key="i"><Icon :name="x.icon" :size="30" /><div><h3>{{ t(x.name.en, x.name.sw) }}</h3><p>{{ t(x.text.en, x.text.sw) }}</p></div></li></ul></div></section>
    <PublicLeaders />
    <PublicServices />
    <PublicNumbers />
    <PublicClasses />

    <PublicProgrammes />
    <PublicGallery />

    <section id="testimonies" class="band dark"><div class="container-xl">
        <div class="d-flex flex-wrap justify-content-between gap-3 mb-4"><h2 class="mb-0">{{ t('What God has done', 'Matendo ya Mungu') }}</h2><RouterLink class="btn btn-gold align-self-start" :to="me ? '/app/testimonies' : '/login'">{{ t('Share your testimony', 'Toa ushuhuda wako') }}</RouterLink></div>
        <PublicTestimonies />
    </div></section>

    <section v-if="page.campaign" id="campaign" class="band gold"><div class="container-xl split even"><div><h2>{{ tr(page.campaign) }}</h2><div class="raised num">{{ money(page.campaign.raised) }}</div></div>
        <div><div class="meter my-3" role="img" :aria-label="percent.toFixed(1) + '%'"><i :style="{ width: percent + '%' }"></i></div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3"><span>{{ percent.toFixed(1) }}% {{ t('of the goal of', 'ya lengo la') }} {{ money(page.campaign.goal) }}</span><RouterLink class="btn btn-dark" :to="me ? '/app/my-contributions' : '/login'">{{ t('Contribute', 'Changia') }}</RouterLink></div></div>
    </div></section>

    <section id="serve" class="band"><div class="container-xl split"><h2>{{ t('Departments you can serve in', 'Idara unazoweza kuhudumu') }}</h2><div class="depts"><div v-for="d in page.departments" :key="d.id" class="dept">{{ cap(tr(d)) }}</div></div></div></section>
    <PublicPartners />
    <SiteFooter />
</template>

<style scoped>.course { display: flex; flex-wrap: wrap; align-items: center; gap: 1.2rem; padding: 1.4rem; border-radius: 1.1rem; background: var(--k-deep); color: #f4f1e6; text-decoration: none; } .course > span { font-size: 2.8rem; } .course div { flex: 1 1 260px; } .course h2 { color: inherit; }

.site-top { background: var(--k-teal); color: var(--k-cream); } .who .words { font-size: 1.25rem; line-height: 1.5; max-width: 46em; }
.hero { position: relative; overflow: hidden; color: var(--k-cream); background: linear-gradient(#142E36, #1C3D47 45%, #3d6a6c 78%, #c99a4a); }
.hero-in { position: relative; z-index: 1; } .hero-text { padding: clamp(28px, 6vw, 84px) 0 12px; } .hero h1 { font-size: clamp(42px, 5vw, 76px); line-height: .98; } .hero p { font-size: 1.25rem; line-height: 1.4; max-width: 34em; color: #dfe9e3; margin: 1rem 0 1.4rem; }
.hero-art { display: block; width: 100%; height: auto; margin-top: -10px; }
@media (min-width: 992px) { .hero { min-height: 600px; } .hero-text { width: 46%; padding-bottom: 170px; } .hero-art { position: absolute; inset: 0; height: 100%; margin: 0; } }
.band { padding: clamp(34px, 3.6vw, 54px) 0; } .band h2 { font-size: clamp(32px, 4vw, 46px); margin-bottom: 1.25rem; } .dark { background: var(--k-teal); color: var(--k-cream); } .gold { background: var(--k-gold); color: var(--k-ink); }
.raised { font-size: clamp(38px, 6vw, 68px); font-weight: 900; line-height: 1; } .meter { background: #c98f28; height: 22px; border-radius: 4px; overflow: hidden; } .meter i { display: block; height: 100%; background: var(--k-deep); }
.depts { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 150px), 1fr)); gap: 0 1.6rem; } .dept { border-top: 1px solid var(--bs-border-color); padding: .7rem 0; font-size: 1.15rem; font-weight: 700; line-height: 1.2; }
/* On a computer the heading stands beside its content, so neither leaves an empty half. */
@media (min-width: 992px) { .split { display: grid; grid-template-columns: minmax(0, 4fr) minmax(0, 8fr); gap: 0 3.5rem; align-items: start; } .split > h2 { margin: 0; } .split.even { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: center; } .even h2 { margin-bottom: .4rem; } .depts { grid-template-columns: repeat(4, minmax(0, 1fr)); } .hero-text { padding-top: clamp(28px, 4.6vw, 70px); } .hero { min-height: 560px; } }
.who h2 { margin-bottom: .9rem; } .intro { display: grid; gap: 1.4rem; } .art { display: block; width: 100%; height: auto; aspect-ratio: 16 / 10; object-fit: cover; object-position: 50% 60%; border-radius: 1rem; } .who .words { margin-bottom: 1.2rem; }
.pillars { list-style: none; margin: 1.6rem 0 0; padding: 0; display: grid; gap: 1.1rem; } .pillars li { display: flex; gap: .9rem; } .pillars .icon { flex: none; width: 56px; height: 56px; display: grid; place-items: center; border-radius: 50%; background: var(--k-gold); color: var(--k-ink); } .pillars h3 { font-size: 1.25rem; margin: 0 0 .2rem; line-height: 1.15; } .pillars p { margin: 0; line-height: 1.4; }
@media (min-width: 768px) { .pillars { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 2rem; margin-top: 2rem; } } @media (min-width: 992px) { .intro { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); gap: 3.2rem; align-items: center; } }
</style>

<script setup>
import { computed } from 'vue';
import { me, store } from '../store';
import { clock, date, dayName, money, t, tr } from '../i18n';
import LangSwitch from '../components/LangSwitch.vue';
import TentScene from '../components/TentScene.vue';
import InstallApp from '../components/InstallApp.vue';
import SiteFooter from '../components/SiteFooter.vue';
import PublicServices from '../components/PublicServices.vue';
import PublicNumbers from '../components/PublicNumbers.vue';
import PublicClasses from '../components/PublicClasses.vue';
const page = computed(() => store.state.public);
const percent = computed(() => Math.min(100, (page.value.campaign.raised / page.value.campaign.goal) * 100));
const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1);
</script>

<template>
    <header class="site-top sticky-top"><div class="container-xl d-flex align-items-center gap-3 py-2">
        <img src="/logo.png" alt="KDTC" width="48" height="48"><b class="fs-4 flex-grow-1">KDTC</b>
        <nav class="d-none d-lg-flex gap-4 fw-bold"><a href="#services">{{ t('Services', 'Huduma') }}</a><a href="#classes">{{ t('Classes', 'Madarasa') }}</a><a href="#programmes">{{ t('Programmes', 'Programu') }}</a><a href="#testimonies">{{ t('Testimonies', 'Shuhuda') }}</a><a v-if="page.campaign" href="#campaign">{{ tr(page.campaign) }}</a></nav>
        <LangSwitch /><RouterLink class="btn btn-sm btn-gold" :to="me ? '/app' : '/login'">{{ me ? t('My account', 'Akaunti') : t('Log in', 'Ingia') }}</RouterLink>
    </div></header>

    <section class="hero"><div class="container-xl hero-in"><div class="hero-text">
        <h1>{{ t('Discipleship that transforms lives', 'Uanafunzi unaobadilisha maisha') }}</h1>
        <p>{{ t('Kingdom Discipleship Training Centre walks with churches to strengthen Christians, through weekly discipleship and the Purpose Discovery Journey. Some programmes run in partner churches, and others at our centre at Bamaga-Sinza, opposite the Institute of Social Work.', 'Kingdom Discipleship Training Centre inashirikiana na makanisa kuwaimarisha Wakristo, kupitia uanafunzi wa kila wiki na Safari ya Kugundua Kusudi. Baadhi ya programu zinaendeshwa kwenye makanisa washirika, na nyingine kwenye kituo chetu kilichopo Bamaga-Sinza, mkabala na Chuo cha Ustawi wa Jamii.') }}</p>
        <div class="d-flex flex-wrap gap-2">
            <RouterLink class="btn btn-gold" to="/register">{{ t('Become a member', 'Jiunge uwe mwanachama') }}</RouterLink>
            <InstallApp v-slot="{ install }"><button class="btn btn-outline-light" @click="install">{{ t('Install the app', 'Weka app kwenye simu') }}</button></InstallApp>
        </div>
    </div></div><TentScene class="hero-art" /></section>

    <PublicServices />
    <PublicNumbers />
    <PublicClasses />

    <section id="programmes" class="band"><div class="container-xl"><div class="row g-4">
        <div class="col-lg-5"><h2>{{ t('Every week', 'Kila wiki') }}</h2>
            <div v-for="w in page.weekly" :key="w.id" class="week"><b>{{ dayName(w.weekday) }}, {{ clock(w.start_time) }}</b>{{ tr(w, 'title') }}<span class="d-block text-secondary">{{ tr(w, 'place') }}</span></div></div>
        <div v-if="page.programmes.length" class="col-lg-7" id="special"><h2>{{ t('Special programmes', 'Programu maalum') }}</h2>
            <div v-for="p in page.programmes" :key="p.id" class="prog"><b>{{ date(p.starts_on, p.month_only) }}<template v-if="p.ends_on"> – {{ date(p.ends_on) }}</template></b><div><h3 class="h5 mb-1">{{ tr(p, 'title') }}</h3><span class="text-secondary">{{ tr(p, 'details') }}</span></div></div></div>
    </div></div></section>

    <section id="testimonies" class="band dark"><div class="container-xl">
        <div class="d-flex flex-wrap justify-content-between gap-3"><h2>{{ t('What God has done', 'Matendo ya Mungu') }}</h2><RouterLink class="btn btn-gold align-self-start" :to="me ? '/app/testimonies' : '/login'">{{ t('Share your testimony', 'Toa ushuhuda wako') }}</RouterLink></div>
        <div class="tes"><article v-for="(x, i) in page.testimonies" :key="i"><h3 class="h4">{{ x.title }}</h3><p class="words mb-2">{{ x.body }}</p><footer class="d-flex align-items-center gap-2"><Avatar v-if="x.photo" :src="x.photo" :name="x.name" :size="56" /><span>{{ x.name ?? t('A KDTC member', 'Mwana-KDTC') }} · {{ date(x.date) }}</span></footer></article></div>
        <p v-if="!page.testimonies.length" class="mb-0">{{ t('Testimonies from members will appear here.', 'Shuhuda za wanachama zitaonekana hapa.') }}</p>
    </div></section>

    <section v-if="page.campaign" id="campaign" class="band gold"><div class="container-xl">
        <h2>{{ tr(page.campaign) }}</h2><div class="raised num">{{ money(page.campaign.raised) }}</div>
        <div class="meter my-3" role="img" :aria-label="percent.toFixed(1) + '%'"><i :style="{ width: percent + '%' }"></i></div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3"><span>{{ percent.toFixed(1) }}% {{ t('of the goal of', 'ya lengo la') }} {{ money(page.campaign.goal) }}</span><RouterLink class="btn btn-dark" :to="me ? '/app/my-contributions' : '/login'">{{ t('Contribute', 'Changia') }}</RouterLink></div>
    </div></section>

    <section class="band"><div class="container-xl"><h2>{{ t('Departments you can serve in', 'Idara unazoweza kuhudumu') }}</h2><div class="row g-0"><div v-for="d in page.departments" :key="d.id" class="col-sm-6 col-lg-4 dept">{{ cap(tr(d)) }}</div></div></div></section>
    <section class="band partner"><div class="container-xl d-lg-flex justify-content-between align-items-center gap-5"><div><h2 class="mb-2">{{ t('Your church can be a KDTC centre', 'Kanisa lako linaweza kuwa kituo cha KDTC') }}</h2><p class="mb-3 mb-lg-0">{{ t('Your people take the Purpose Discovery Journey in their own church. Send an application, and KDTC will review it and contact you.', 'Washirika wako wanapitia Safari ya Kugundua Kusudi wakiwa kwenye kanisa lao. Tuma ombi, KDTC italipitia na kuwasiliana nawe.') }}</p></div><RouterLink class="btn btn-dark btn-lg flex-shrink-0" to="/partner">{{ t('Apply as a partner church', 'Omba ushirika wa kanisa') }}</RouterLink></div></section>
    <SiteFooter />
</template>

<style scoped>
.site-top { background: var(--k-teal); color: var(--k-cream); } .site-top nav a { color: inherit; text-decoration: none; }
.hero { position: relative; overflow: hidden; color: var(--k-cream); background: linear-gradient(#142E36, #1C3D47 45%, #3d6a6c 78%, #c99a4a); }
.hero-in { position: relative; z-index: 1; } .hero-text { padding: clamp(28px, 6vw, 84px) 0 12px; } .hero h1 { font-size: clamp(42px, 5vw, 76px); line-height: .98; } .hero p { font-size: 1.25rem; line-height: 1.4; max-width: 34em; color: #dfe9e3; margin: 1rem 0 1.4rem; }
.hero-art { display: block; width: 100%; height: auto; margin-top: -10px; }
@media (min-width: 992px) { .hero { min-height: 600px; } .hero-text { width: 46%; padding-bottom: 170px; } .hero-art { position: absolute; inset: 0; height: 100%; margin: 0; } }
.band { padding: clamp(36px, 5vw, 72px) 0; } .band h2 { font-size: clamp(32px, 4vw, 46px); margin-bottom: 1.25rem; } .dark { background: var(--k-teal); color: var(--k-cream); } .gold { background: var(--k-gold); }
.week { border-top: 3px solid var(--k-gold); padding: .6rem 0 1.2rem; } .week b { display: block; font-size: 1.75rem; font-weight: 900; line-height: 1.1; }
.prog { display: grid; grid-template-columns: 108px minmax(0, 1fr); gap: 1rem; padding: .9rem 0; border-top: 1px solid var(--bs-border-color); } .prog > b { color: var(--k-act); }
.tes { columns: 300px; column-gap: 28px; } .tes article { break-inside: avoid; border-top: 2px solid #8FB5AF; padding: 1.1rem 0 1.4rem; } .tes footer { color: var(--k-soft); }
.raised { font-size: clamp(38px, 6vw, 68px); font-weight: 900; line-height: 1; } .meter { background: #c98f28; height: 22px; border-radius: 4px; overflow: hidden; } .meter i { display: block; height: 100%; background: var(--k-deep); }
.dept { border-top: 1px solid var(--bs-border-color); padding: .8rem 0; font-size: 1.2rem; font-weight: 700; } .partner { background: #d5e4dd; } .partner p { font-size: 1.2rem; max-width: 40em; }
</style>

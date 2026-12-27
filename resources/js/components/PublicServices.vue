<script setup>
import { computed } from 'vue';
import { me, store } from '../store';
import { t } from '../i18n';
/** What KDTC offers and where. A service opens its place on this page, or the app; someone without an account registers first. */
const page = computed(() => store.state.public);
const active = computed(() => me.value?.status === 'active');
const app = (path) => (active.value ? `/app/${path}` : '/register');
const go = computed(() => (active.value ? t('Open', 'Fungua') : t('Join to begin', 'Jiunge uanze')));
const services = computed(() => [
    { name: t('Purpose Discovery Journey', 'Safari ya Kugundua Kusudi'), text: t('Ten weeks of classes that end with a certificate.', 'Madarasa ya wiki kumi, unahitimu na kupata cheti.'), where: t('Our centre and partner churches', 'Kituo chetu na makanisa washirika'), to: '/#classes', act: t('See the classes', 'Tazama madarasa') },
    { name: t('Weekly discipleship', 'Discipleship ya kila wiki'), text: t('Learn the Word together every week.', 'Tunajifunza Neno pamoja kila wiki.'), to: '/#programmes', act: t('See days and times', 'Tazama siku na muda') },
    page.value.programmes.length && { name: t('Special programmes', 'Programu maalum'), text: t('Gatherings and teachings through the year.', 'Makusanyiko na mafundisho ya mwaka mzima.'), to: '/#special', act: t('See the programmes', 'Tazama programu') },
    { name: t('Calling Discovery', 'Ugunduzi wa Wito'), text: t('Questions that help you see how God has made you to serve.', 'Maswali yanayokusaidia kuona namna Mungu alivyokuumba kutumika.'), where: t('In the app', 'Ndani ya app'), to: app('calling'), act: go.value },
    { name: t('Spiritual growth check', 'Kupima ukuaji wa kiroho'), text: t('See where you stand and what your next step is.', 'Ona ulipo na hatua yako inayofuata.'), where: t('In the app', 'Ndani ya app'), to: app('growth'), act: go.value },
    { name: t('Library', 'Maktaba'), text: t('Teaching in video, audio and documents.', 'Mafundisho kwa video, sauti na hati.'), where: t('In the app', 'Ndani ya app'), to: '/#library', act: t('See the teachings', 'Tazama mafundisho') },
    { name: t('Prayer', 'Maombi'), text: t('Send a request, and we pray with you.', 'Tuma ombi lako, tuombe pamoja nawe.'), where: t('In the app', 'Ndani ya app'), to: app('prayer'), act: go.value },
    { name: t('Partner churches', 'Ushirika wa makanisa'), text: t('Bring the programmes to your own church.', 'Leta programu kwenye kanisa lako.'), to: '/partner', act: t('Send an application', 'Tuma ombi la ushirika') },
].filter(Boolean));
</script>

<template>
    <section id="services" class="services"><div class="container-xl">
        <div class="side"><h2>{{ t('What we offer', 'Huduma zetu') }}</h2>
            <div class="place"><h3>{{ t('At our centre', 'Kwenye kituo chetu') }}</h3><p v-if="page.contact.address">{{ t(page.contact.address_en || page.contact.address, page.contact.address) }}</p><a v-if="page.contact.map" :href="page.contact.map" target="_blank" rel="noopener noreferrer">{{ t('Open the map', 'Fungua ramani') }}</a></div>
            <div class="place"><h3>{{ t('Through partner churches', 'Kupitia makanisa washirika') }}</h3><p v-if="page.centres.length">{{ page.centres.map((c) => [c.church || c.name, c.region].filter(Boolean).join(', ')).join(' · ') }}</p><p v-else>{{ t('Some programmes run inside churches that work with us.', 'Baadhi ya programu zinaendeshwa ndani ya makanisa tunayoshirikiana nayo.') }}</p><RouterLink to="/partner">{{ t('Bring KDTC to your church', 'Leta KDTC kwenye kanisa lako') }}</RouterLink></div></div>
        <ul><li v-for="s in services" :key="s.name"><RouterLink :to="s.to"><span class="name">{{ s.name }}</span><span class="text">{{ s.text }}</span><span v-if="s.where" class="where">{{ s.where }}</span><span class="act">{{ s.act }} <span aria-hidden="true">→</span></span></RouterLink></li></ul>
    </div></section>
</template>

<style scoped>
.services { padding: clamp(36px, 5vw, 72px) 0; } h2 { font-size: clamp(34px, 4.4vw, 54px); margin-bottom: 1.25rem; } .place { border-left: 4px solid var(--k-gold); padding: .1rem 0 .1rem 1rem; margin-bottom: 1.4rem; } .place h3 { font-size: 1.3rem; margin-bottom: .3rem; } .place p { margin: 0 0 .25rem; }
ul { list-style: none; padding: 0; margin: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: 0 2.5rem; } li a { display: flex; flex-direction: column; height: 100%; padding: 1.1rem 0 1.2rem; border-top: 2px solid var(--k-teal); color: inherit; text-decoration: none; }
.name { font-size: 1.5rem; font-weight: 900; line-height: 1.1; } .text { margin-top: .3rem; } .where { color: #4B656C; font-size: .95rem; } .act { margin-top: auto; padding-top: .6rem; color: var(--k-act); font-weight: 800; } a:hover .act { text-decoration: underline; }
@media (min-width: 992px) { .container-xl { display: grid; grid-template-columns: minmax(0, 4fr) minmax(0, 8fr); gap: 4rem; } }
</style>

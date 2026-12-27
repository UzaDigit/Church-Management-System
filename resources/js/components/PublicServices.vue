<script setup>
import { computed } from 'vue';
import { me, store } from '../store';
import { t } from '../i18n';
/** What KDTC offers and where. A service opens its place on this page, or the app; someone without an account registers first. */
const page = computed(() => store.state.public);
const active = computed(() => me.value?.status === 'active');
const app = (path) => (active.value ? `/app/${path}` : '/register');
const go = computed(() => (active.value ? t('Open', 'Fungua') : t('Join to begin', 'Jiunge uanze')));
const centres = computed(() => t('Our centre and our partners', 'Kituo chetu na washirika wetu')); const inside = computed(() => t('In the app', 'Ndani ya app'));
// The words are config/front.php, or the administrator's own.
const PLACES = computed(() => ({ journey: { where: centres.value, to: '/#classes', act: t('See the classes', 'Tazama madarasa') }, weekly: { to: '/#programmes', act: t('See days and times', 'Tazama siku na muda') }, special: { to: '/#special', act: t('See the programmes', 'Tazama programu'), off: !page.value.programmes.length }, bible: { where: inside.value, to: app('bible'), act: go.value }, calling: { where: inside.value, to: app('calling'), act: go.value }, growth: { where: inside.value, to: app('growth'), act: go.value }, library: { where: inside.value, to: '/#library', act: t('See the teachings', 'Tazama mafundisho') }, prayer: { where: inside.value, to: app('prayer'), act: go.value }, partners: { to: '/#partner', act: t('See how', 'Ona jinsi ya kujiunga') } }));
const services = computed(() => Object.entries(page.value.front.services).filter(([k, s]) => !s.off && !PLACES.value[k].off).map(([k, s]) => ({ ...PLACES.value[k], name: t(s.name.en, s.name.sw), text: t(s.text.en, s.text.sw) })));
</script>

<template>
    <section id="services" class="services"><div class="container-xl">
        <div class="side"><h2>{{ t('What we offer', 'Huduma zetu') }}</h2>
            <div class="place"><h3>{{ t('At our centre', 'Kwenye kituo chetu') }}</h3><p v-if="page.contact.address">{{ t(page.contact.address_en || page.contact.address, page.contact.address) }}</p><a v-if="page.contact.map" :href="page.contact.map" target="_blank" rel="noopener noreferrer">{{ t('Open the map', 'Fungua ramani') }}</a></div>
            <div class="place"><h3>{{ t('Through our partners', 'Kupitia washirika wetu') }}</h3><p v-if="page.centres.length">{{ page.centres.map((c) => [c.church || c.name, c.region].filter(Boolean).join(', ')).join(' · ') }}</p><p v-else>{{ t('Some programmes run inside churches and organisations that work with us.', 'Baadhi ya programu zinaendeshwa ndani ya makanisa na taasisi tunazoshirikiana nazo.') }}</p><RouterLink to="/#partner">{{ t('Bring KDTC to your church or organisation', 'Leta KDTC kwenye kanisa au taasisi yako') }}</RouterLink></div></div>
        <ul><li v-for="s in services" :key="s.name"><RouterLink :to="s.to"><span class="name">{{ s.name }}</span><span class="text">{{ s.text }}</span><span v-if="s.where" class="where">{{ s.where }}</span><span class="act">{{ s.act }} <span aria-hidden="true">→</span></span></RouterLink></li></ul>
    </div></section>
</template>

<style scoped>
.services { padding: clamp(34px, 3.6vw, 54px) 0; } h2 { font-size: clamp(34px, 4.4vw, 54px); margin-bottom: 1.25rem; } .place { border-left: 4px solid var(--k-gold); padding: .1rem 0 .1rem 1rem; margin-bottom: 1.4rem; } .place h3 { font-size: 1.3rem; margin-bottom: .3rem; } .place p { margin: 0 0 .25rem; }
ul { list-style: none; padding: 0; margin: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr)); gap: 0 2rem; } li a { display: flex; flex-direction: column; height: 100%; padding: .9rem 0 1rem; border-top: 2px solid var(--t-act); color: inherit; text-decoration: none; }
.name { font-size: 1.35rem; font-weight: 900; line-height: 1.1; } .text { margin-top: .3rem; } .where { color: var(--t-dim); font-size: .95rem; } .act { margin-top: auto; padding-top: .6rem; color: var(--t-act); font-weight: 800; } a:hover .act { text-decoration: underline; }
@media (min-width: 992px) { .container-xl { display: grid; grid-template-columns: minmax(0, 3.2fr) minmax(0, 8.8fr); gap: 3rem; } h2 { font-size: 46px; } }
@media (max-width: 575px) { li a { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 .8rem; align-items: center; padding: .75rem 0; } .name, .text { grid-column: 1; } .text { margin-top: .1rem; line-height: 1.35; } .where { display: none; } .act { grid-column: 2; grid-row: 1 / span 2; margin: 0; padding: 0; font-size: 0; } .act span { font-size: 1.6rem; } }
</style>

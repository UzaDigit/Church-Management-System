<script setup>
import { computed } from 'vue';
import { me, store, usePage } from '../store';
import { locale, t, tr } from '../i18n';
import HelpLine from './HelpLine.vue';
/** Churches already working with KDTC, what a church gains, and how to apply. */
const page = usePage('public/partners', { partners: [], total: {} });
const n = (x) => x.toLocaleString('en-US');
const gains = computed(() => { const g = store.state.public.front.gains; return t(g.en, g.sw).split('\n').map((x) => x.trim()).filter(Boolean); });
const facts = (p) => [[p.trained, t('trained', 'waliofundishwa')], [p.graduated, t('graduated', 'waliohitimu')], [p.classes, p.classes === 1 ? t('class', 'darasa') : t('classes', 'madarasa')]].filter((f) => f[0] > 0);
const about = (p) => [p.place || p.region, p.partner_since && t('Partner since ', 'Mshirika tangu ') + p.partner_since.slice(0, 4), p.church_members && t(`${n(p.church_members)} church members`, `Washirika ${n(p.church_members)}`)].filter(Boolean).join(' · ');
const first = (x) => x.split(/\s+/).filter((w) => w.length > 2).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
</script>

<template>
    <section id="partner" class="partner"><div class="container-xl">
        <template v-if="page.data.partners.length"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h2>{{ t('Churches we work with', 'Makanisa tunayoshirikiana nayo') }}</h2><RouterLink v-if="me?.role === 'admin'" class="btn btn-sm btn-primary" to="/app/partners">{{ t('Change', 'Badili') }}</RouterLink></div><p v-if="page.data.total.trained && page.data.partners.length > 1" class="sum">{{ t(`Together: ${n(page.data.partners.length)} churches, ${n(page.data.total.trained)} people trained.`, `Kwa pamoja: makanisa ${n(page.data.partners.length)}, watu ${n(page.data.total.trained)} wamefundishwa.`) }}</p>
            <ul class="churches"><li v-for="p in page.data.partners" :key="p.id"><header><img v-if="p.logo" :src="p.logo" :alt="t('Logo of ', 'Logo ya ') + p.church" width="88" height="88" loading="lazy"><span v-else class="none" aria-hidden="true">{{ first(p.church) }}</span><div><h3>{{ p.church }}</h3><p>{{ about(p) }}</p></div></header>
                <dl v-if="facts(p).length"><div v-for="f in facts(p)" :key="f[1]"><dt class="num">{{ n(f[0]) }}</dt><dd>{{ f[1] }}</dd></div></dl><p v-if="tr(p, 'about')" class="words mb-0">{{ tr(p, 'about') }}</p><blockquote v-if="tr(p, 'quote')">{{ tr(p, 'quote') }}<cite>{{ p.quote_by }}</cite></blockquote><a v-if="p.website" :href="p.website" target="_blank" rel="noopener noreferrer">{{ t('Visit their page', 'Tembelea ukurasa wao') }}</a></li></ul></template>
        <div class="invite"><div><h2>{{ t('Your church can be a KDTC centre', 'Kanisa lako linaweza kuwa kituo cha KDTC') }}</h2><p>{{ t('Your people take the Purpose Discovery Journey in their own church.', 'Washirika wako wanapitia Safari ya Kugundua Kusudi wakiwa kwenye kanisa lao.') }}</p><RouterLink class="btn btn-dark btn-lg wide" to="/partner">{{ t('Apply as a partner church', 'Omba ushirika wa kanisa') }}</RouterLink><HelpLine topic="partners" class="mt-3" :words="t('Shalom, I have a question about partner churches.', 'Shalom, nina swali kuhusu ushirika wa makanisa.')" /></div>
            <div v-if="gains.length"><h3>{{ t('What your church gains', 'Kanisa lako linanufaikaje') }}</h3><ul class="gains"><li v-for="g in gains" :key="g">{{ g }}</li></ul></div>
            <div><h3>{{ t('How it begins', 'Inaanzaje') }}</h3><ol><li>{{ t('Fill in the application.', 'Jaza fomu ya ombi.') }}</li><li>{{ t('KDTC reviews it and talks with your leaders.', 'KDTC inalipitia na kuzungumza na viongozi wako.') }}</li><li>{{ t('Your centre opens, and your people register.', 'Kituo chako kinafunguliwa, na washirika wako wanajisajili.') }}</li></ol></div></div>
    </div></section>
</template>

<style scoped>
.partner { background: #d5e4dd; padding: clamp(36px, 5vw, 72px) 0; } h2 { font-size: clamp(32px, 4vw, 46px); margin-bottom: .8rem; } h3 { font-size: 1.4rem; line-height: 1.15; } p { font-size: 1.1rem; } .sum { font-weight: 700; }
ul, ol { margin: 0; } .churches { list-style: none; padding: 0; margin: 1.2rem 0 clamp(2.4rem, 5vw, 4rem); display: grid; gap: 1.25rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 330px), 1fr)); } .churches > li { background: #fff; border-radius: .8rem; padding: 1.3rem; display: grid; gap: 1rem; align-content: start; }
header { display: flex; gap: 1rem; align-items: center; } header img, .none { flex: none; width: 88px; height: 88px; border-radius: .6rem; object-fit: contain; } .none { display: flex; align-items: center; justify-content: center; background: var(--k-teal); color: var(--k-gold); font-size: 1.9rem; font-weight: 900; } header h3 { margin: 0 0 .2rem; } header p { margin: 0; font-size: 1rem; color: #4B656C; }
dl { display: flex; flex-wrap: wrap; gap: .4rem 1.8rem; margin: 0; padding: .8rem 0; border: solid var(--k-gold); border-width: 2px 0 0; } dt { font-size: 2rem; line-height: 1; font-weight: 900; } dd { margin: 0; } blockquote { margin: 0; border-left: 4px solid var(--k-gold); padding-left: 1rem; font-size: 1.1rem; font-weight: 700; } cite { display: block; font-style: normal; font-weight: 400; font-size: 1rem; color: #4B656C; margin-top: .3rem; }
.invite { display: grid; gap: 2rem 3rem; } .gains, ol { padding-left: 1.2rem; font-size: 1.1rem; } .gains li, ol li { padding: .25rem 0; } @media (min-width: 992px) { .invite { grid-template-columns: minmax(0, 5fr) minmax(0, 4fr) minmax(0, 3fr); } }
</style>

<script setup>
import { computed } from 'vue';
import { me, store, usePage } from '../store';
import { UMBRELLAS } from '../labels';
import { t, tr } from '../i18n';
import HelpLine from './HelpLine.vue';
import Icon from './Icon.vue';
/** Churches and faith-based organisations already working with KDTC, then what each kind gains and how to apply. */
const page = usePage('public/partners', { partners: [], total: {} });
const n = (x) => x.toLocaleString('en-US');
const lines = (g) => t(g.en, g.sw).split('\n').map((x) => x.trim()).filter(Boolean);
const WAYS = computed(() => { const f = store.state.public.front; return [
    { kind: 'church', icon: 'home', title: t('For churches', 'Kwa makanisa'), text: t('Your church becomes a KDTC centre, and your people take the Purpose Discovery Journey where they already worship.', 'Kanisa lako linakuwa kituo cha KDTC, na washirika wako wanapitia Safari ya Kugundua Kusudi pale pale wanapoabudu.'), gains: lines(f.gains) },
    { kind: 'organisation', icon: 'people', title: t('For faith-based organisations', 'Kwa taasisi za kidini'), text: t('Get training for your leaders and members, or open a centre inside your organisation.', 'Pata mafunzo kwa viongozi na wanachama wako, au fungua kituo ndani ya taasisi yako.'), gains: lines(f.gains_org) }]; });
const STEPS = computed(() => [[t('Fill in the form', 'Jaza fomu'), t('Choose partnership or a training topic.', 'Chagua ushirika au mada ya mafunzo.')], [t('We talk', 'Tunazungumza'), t('KDTC reviews the request and speaks with your leaders.', 'KDTC inapitia ombi na kuzungumza na viongozi wako.')], [t('We begin', 'Tunaanza'), t('Your centre opens, or your training is held on the day agreed.', 'Kituo chako kinafunguliwa, au mafunzo yanafanyika siku tuliyokubaliana.')]]);
const facts = (p) => [[p.trained, t('trained', 'waliofundishwa')], [p.graduated, t('graduated', 'waliohitimu')], [p.classes, p.classes === 1 ? t('class', 'darasa') : t('classes', 'madarasa')]].filter((f) => f[0] > 0);
const body = (p) => (p.umbrella === 'other' ? p.umbrella_name : p.umbrella && p.umbrella !== 'none' ? UMBRELLAS[p.umbrella]().split(':')[0] : null);
const place = (p) => [...new Set((p.place || p.region || '').split(', '))].filter(Boolean).join(', ');
const about = (p) => [place(p), p.partner_since && t('Partner since ', 'Mshirika tangu ') + p.partner_since.slice(0, 4), p.church_members && t(`${n(p.church_members)} members`, `${p.kind === 'organisation' ? 'Wanachama' : 'Washirika'} ${n(p.church_members)}`)].filter(Boolean).join(' · ');
const first = (x) => x.split(/\s+/).filter((w) => w.length > 2).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
</script>

<template>
    <section id="partner" class="partner"><div class="container-xl">
        <template v-if="page.data.partners.length"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h2>{{ t('Our partners', 'Washirika wetu') }}</h2><RouterLink v-if="me?.role === 'admin'" class="btn btn-sm btn-primary" to="/app/partners">{{ t('Change', 'Badili') }}</RouterLink></div><p class="lead-in">{{ t('Churches and faith-based organisations that work with KDTC.', 'Makanisa na taasisi za kidini zinazofanya kazi na KDTC.') }}<template v-if="page.data.total.trained && page.data.partners.length > 1">{{ ' ' + t(`Together they have ${n(page.data.total.trained)} people trained.`, `Kwa pamoja, watu ${n(page.data.total.trained)} wamefundishwa.`) }}</template></p>
            <ul class="who" :class="{ few: page.data.partners.length <= 2 }"><li v-for="p in page.data.partners" :key="p.id"><header><img v-if="p.logo" :src="p.logo" :alt="t('Logo of ', 'Logo ya ') + p.church" width="88" height="88" loading="lazy"><span v-else class="none" aria-hidden="true">{{ first(p.church) }}</span><div><span class="kind">{{ [p.kind === 'organisation' ? t('Organisation', 'Taasisi') : t('Church', 'Kanisa'), body(p)].filter(Boolean).join(' · ') }}</span><h3>{{ p.church }}</h3><p>{{ about(p) }}</p></div></header>
                <dl v-if="facts(p).length"><div v-for="f in facts(p)" :key="f[1]"><dt class="num">{{ n(f[0]) }}</dt><dd>{{ f[1] }}</dd></div></dl><p v-if="tr(p, 'about')" class="words mb-0">{{ tr(p, 'about') }}</p><blockquote v-if="tr(p, 'quote')">{{ tr(p, 'quote') }}<cite>{{ p.quote_by }}</cite></blockquote><a v-if="p.website" :href="p.website" target="_blank" rel="noopener noreferrer">{{ t('Visit their page', 'Tembelea ukurasa wao') }}</a></li></ul></template>

        <h2>{{ t('Work with KDTC', 'Fanya kazi na KDTC') }}</h2><p class="lead-in">{{ t('Whether you lead a church or a faith-based organisation, there is a way for your people to be trained.', 'Uwe unaongoza kanisa au taasisi ya kidini, ipo njia ya watu wako kufundishwa.') }}</p>
        <div class="ways"><article v-for="w in WAYS" :key="w.kind" :class="w.kind"><span class="mark"><Icon :name="w.icon" :size="30" /></span><h3>{{ w.title }}</h3><p>{{ w.text }}</p><ul><li v-for="g in w.gains" :key="g"><Icon name="check" :size="20" /><span>{{ g }}</span></li></ul>
            <div class="acts"><RouterLink class="btn btn-gold btn-lg" :to="`/partner?kind=${w.kind}`">{{ t('Apply for partnership', 'Omba ushirika') }}</RouterLink><RouterLink class="btn btn-outline-light btn-lg" :to="`/partner?topic=&kind=${w.kind}`">{{ t('Request a training', 'Omba mafunzo') }}</RouterLink></div></article></div>

        <ol class="steps" :aria-label="t('How it begins', 'Inaanzaje')"><li v-for="s in STEPS" :key="s[0]"><b>{{ s[0] }}</b><span>{{ s[1] }}</span></li></ol>
        <HelpLine topic="partners" :label="t('Do you have a question first?', 'Una swali kwanza?')" :words="t('Shalom, I have a question about working with KDTC as a church or organisation.', 'Shalom, nina swali kuhusu kanisa au taasisi yetu kushirikiana na KDTC.')" />
    </div></section>
</template>

<style scoped>
.partner { background: var(--c-wash); padding: clamp(34px, 3.6vw, 54px) 0; } h2 { font-size: clamp(32px, 4vw, 46px); margin-bottom: .5rem; } h3 { font-size: 1.4rem; line-height: 1.15; } p { font-size: 1.1rem; } .lead-in { font-size: 1.2rem; max-width: 42em; margin-bottom: 1.3rem; } ul, ol { list-style: none; margin: 0; padding: 0; }
.who { margin-bottom: clamp(2rem, 3.4vw, 2.8rem); display: grid; gap: 1.25rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 330px), 1fr)); } .who > li { background: var(--c-raise); border-radius: .9rem; padding: 1.3rem; display: grid; gap: 1rem; align-content: start; }
header { display: flex; gap: 1rem; align-items: center; } header img, .none { flex: none; width: 88px; height: 88px; border-radius: .6rem; object-fit: contain; } .none { display: flex; align-items: center; justify-content: center; background: var(--k-teal); color: var(--k-gold); font-size: 1.9rem; font-weight: 900; } header h3 { margin: .1rem 0 .2rem; } header p { margin: 0; font-size: 1rem; color: var(--t-dim); } .kind { color: var(--t-act); font-weight: 800; font-size: .95rem; }
dl { display: flex; flex-wrap: wrap; gap: .4rem 1.8rem; margin: 0; padding: .8rem 0 0; border-top: 2px solid var(--k-gold); } dt { font-size: 2rem; line-height: 1; font-weight: 900; } dd { margin: 0; } blockquote { margin: 0; border-left: 4px solid var(--k-gold); padding-left: 1rem; font-size: 1.1rem; font-weight: 700; } cite { display: block; font-style: normal; font-weight: 400; font-size: 1rem; color: var(--t-dim); margin-top: .3rem; }
.ways { display: grid; gap: 1.25rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 400px), 1fr)); } .ways article { display: flex; flex-direction: column; border-radius: 1rem; padding: clamp(1.4rem, 3vw, 2.2rem); color: var(--k-cream); background: var(--k-teal); } .ways .organisation { background: var(--k-act); } .mark { width: 62px; height: 62px; border-radius: 50%; display: grid; place-items: center; background: var(--k-gold); color: var(--k-ink); margin-bottom: 1rem; } .ways h3 { font-size: clamp(1.7rem, 3vw, 2.1rem); }
.ways ul { display: grid; gap: .65rem; margin: .2rem 0 1.6rem; } .ways li { display: flex; gap: .7rem; font-size: 1.08rem; line-height: 1.4; } .ways li .icon { color: var(--k-gold); margin-top: .1rem; } .acts { margin-top: auto; display: flex; flex-wrap: wrap; gap: .6rem; } .acts .btn { flex: 1 1 190px; }
.steps { counter-reset: s; display: grid; gap: 1.2rem 2rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); margin: 1.8rem 0; } .steps li { counter-increment: s; position: relative; padding-left: 3.4rem; } .steps li::before { content: counter(s); position: absolute; left: 0; top: 0; width: 2.5rem; height: 2.5rem; border-radius: 50%; display: grid; place-items: center; border: 3px solid var(--t-act); font-weight: 900; font-size: 1.2rem; } .steps b { display: block; font-size: 1.25rem; line-height: 1.2; }
@media (min-width: 992px) { .who.few { grid-template-columns: 1fr 1fr; } .who.few > li:only-child { grid-column: 1 / -1; } .ways article { padding: 1.7rem 1.9rem; } .steps { margin: 1.5rem 0 1.2rem; } }
@media (max-width: 575px) { .acts .btn { flex: 1 1 0; padding-inline: .4rem; font-size: 1.05rem; min-width: 0; } .ways article { padding: 1.3rem 1.2rem; } }
</style>

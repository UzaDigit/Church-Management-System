<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import Icon from '../components/Icon.vue';
import LegalText from '../components/LegalText.vue';
import SiteFooter from '../components/SiteFooter.vue';
import LangSwitch from '../components/LangSwitch.vue';
import ThemeSwitch from '../components/ThemeSwitch.vue';
import { me, say, usePage } from '../store';
import { date, locale, named, t, tr, undated } from '../i18n';
/** The notes of one open lesson, for anyone. After reading, a visitor is invited to register and go on. */
const route = useRoute();
const page = usePage(() => `public/lessons/${route.params.id}`, { lesson: null });
const x = computed(() => page.data.lesson); const c = computed(() => x.value.class);
watch(() => route.params.id, () => { page.data.lesson = null; page.reload(); scrollTo(0, 0); });
const journey = computed(() => c.value.kind === 'journey');
const part = (n) => (journey.value ? t(`Week ${n}`, `Wiki ya ${n}`) : t(`Lesson ${n}`, `Somo la ${n}`));
const title = computed(() => tr(x.value, 'title')); watch(x, (v) => { if (v) document.title = `${title.value} | KDTC`; });
const notes = computed(() => t(x.value.notes_en || x.value.notes, x.value.notes || x.value.notes_en) ?? '');
// Written in one language only: say so to whoever chose the other.
const other = computed(() => (locale.lang === 'en' ? !x.value.notes_en && 'These notes are in Swahili for now.' : !x.value.notes && 'Maelezo haya kwa sasa yako kwa Kiingereza.'));
const minutes = computed(() => Math.max(1, Math.round(notes.value.split(/\s+/).length / 180)));
const active = computed(() => me.value?.status === 'active');
const gains = computed(() => [['people', t('Learn with others and ask your teacher', 'Jifunze na wengine na umuulize mwalimu')], ['calendar', t(`Follow all ${c.value.lessons} lessons, each on its day`, `Fuata masomo yote ${c.value.lessons}, kila moja siku yake`)], ['school', journey.value ? t(`Take ${x.value.needed} classes and receive a certificate`, `Hudhuria madarasa ${x.value.needed} upate cheti`) : t(`Take ${x.value.needed} lessons and receive a certificate`, `Hudhuria masomo ${x.value.needed} upate cheti`)]].filter(Boolean));
const share = () => `https://wa.me/?text=${encodeURIComponent(`${title.value} (${named(c.value)}, KDTC)\n${location.origin}/somo/${x.value.id}`)}`;
const copied = ref(false); const copy = async () => { try { await navigator.clipboard.writeText(`${location.origin}/somo/${x.value.id}`); copied.value = true; say(t('Link copied', 'Link imenakiliwa')); } catch { /* the WhatsApp button remains */ } };
const to = computed(() => (active.value ? { name: 'classes' } : { name: 'register', query: c.value.enrolling ? { class: c.value.id } : {} }));
</script>

<template>
    <div class="reading"><header class="bar"><div class="container-xl d-flex align-items-center gap-2 gap-sm-3 py-2"><RouterLink to="/"><img src="/logo.png" alt="KDTC" width="48" height="48"></RouterLink><b class="site-name">Kingdom Discipleship Training Centre</b><ThemeSwitch /><LangSwitch /><RouterLink v-if="x" class="btn btn-sm btn-gold rounded-pill px-3" :to="to">{{ active ? t('My classes', 'Madarasa') : t('Join', 'Jiunge') }}</RouterLink></div></header>
        <main v-if="x"><div class="cover"><img v-if="x.picture" :src="t(x.picture_en ?? x.picture, x.picture)" alt="" width="960" height="540"></div>
            <article class="sheet"><RouterLink class="back" :to="`/#class-${c.id}`">← {{ named(c) }}</RouterLink>
                <h1>{{ title }}</h1><p class="meta">{{ [title === part(x.week) ? null : part(x.week), t(x.verse_en ?? x.verse, x.verse), x.teacher, t(`${minutes} min read`, `Dakika ${minutes} kusoma`)].filter(Boolean).join(' · ') }}</p>
                <p v-if="x.about" class="lead">{{ t(x.about_en, x.about) }}</p><p v-if="other" class="other">{{ other }}</p><LegalText class="text" :text="notes" />
                <div class="share"><a class="btn btn-sm btn-outline-primary" :href="share()" target="_blank" rel="noopener"><Icon name="whatsapp" class="me-2" />{{ t('Share this lesson', 'Shirikisha somo hili') }}</a><button type="button" class="btn btn-sm btn-outline-primary" @click="copy">{{ copied ? '✓ ' : '' }}{{ t('Copy the link', 'Nakili link') }}</button></div></article>
            <section class="invite"><div><h2>{{ active ? t('Go on in your class', 'Endelea kwenye darasa lako') : t('This is only the beginning', 'Huu ni mwanzo tu') }}</h2><p>{{ active ? t('Enrol and take the lesson with the others.', 'Jiandikishe na uhudhurie somo pamoja na wengine.') : t(`Become a KDTC member and walk through “${named(c)}” with us. It is free and takes two minutes.`, `Kuwa mwanachama wa KDTC utembee nasi kwenye "${named(c)}". Ni bure na inachukua dakika mbili.`) }}</p>
                    <div class="d-flex flex-wrap align-items-center gap-3"><RouterLink class="btn btn-gold btn-lg" :to="to">{{ active ? t('Open my classes', 'Fungua madarasa yangu') : t('Register free', 'Jisajili bure') }}</RouterLink><RouterLink v-if="!me" class="in" to="/login">{{ t('I am already a member', 'Tayari ni mwanachama') }}</RouterLink></div></div>
                <ul><li v-for="g in gains" :key="g[1]"><Icon :name="g[0]" :size="24" />{{ g[1] }}</li></ul></section>
            <section v-if="x.next" class="more"><h2>{{ t('Next lesson', 'Somo linalofuata') }}</h2><component :is="x.next.open ? 'RouterLink' : 'div'" class="next" :to="x.next.open ? `/somo/${x.next.id}` : undefined"><img v-if="x.next.picture" :src="t(x.next.picture_en ?? x.next.picture, x.next.picture)" alt="" loading="lazy"><div><b>{{ tr(x.next, 'title') }}</b><span>{{ x.next.open ? t('Read now', 'Soma sasa') : undated(x.next) ? t('The date will be announced', 'Tarehe itatangazwa') : t('Begins ', 'Litaanza ') + date(x.next.held_on) }}</span></div></component></section></main>
        <main v-else-if="page.problem" class="sheet"><h1>{{ t('This lesson is not open', 'Somo hili halijafunguliwa') }}</h1><p>{{ t('It may not have begun yet, or it is only for the students of the class.', 'Huenda bado halijaanza, au ni kwa wanafunzi wa darasa tu.') }}</p><RouterLink class="btn btn-primary" to="/#classes">{{ t('See the classes', 'Tazama madarasa') }}</RouterLink></main>
        <main v-else style="min-height: 60vh"></main>
        <SiteFooter /></div>
</template>

<style scoped>
.bar { background: var(--k-teal); color: var(--k-cream); } main { padding-bottom: 3rem; } ul { list-style: none; margin: 0; padding: 0; }
.cover { background: var(--k-deep); } .cover img { display: block; width: 100%; max-width: 1080px; height: auto; max-height: 440px; object-fit: cover; object-position: 50% 0; margin: 0 auto; }
.sheet { position: relative; max-width: 780px; margin: -2.2rem auto 0; padding: clamp(1.3rem, 4vw, 3rem); background: var(--c-card); border-radius: 1rem; } main.sheet { margin-top: 2rem; min-height: 50vh; } .back { font-weight: 700; } h1 { font-size: clamp(2.2rem, 5vw, 3.4rem); line-height: 1.02; margin: .8rem 0 .4rem; } .meta { color: var(--t-dim); margin-bottom: 1.4rem; }
.other { background: var(--c-soft); border-radius: .5rem; padding: .6rem .9rem; } .text { font-size: 1.22rem; line-height: 1.65; } .text :deep(p) { margin-bottom: 1.1rem; } .text :deep(h2) { font-size: 1.6rem; } .text :deep(ul) { list-style: disc; padding-left: 1.3rem; } .share { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: 1.6rem; padding-top: 1.2rem; border-top: 1px solid var(--c-line); }
.invite { max-width: 1080px; margin: 1.8rem auto 0; padding: clamp(1.4rem, 4vw, 2.8rem); display: grid; gap: 1.6rem 3rem; background: var(--k-teal); color: var(--k-cream); border-radius: 1rem; } .invite h2 { font-size: clamp(1.9rem, 4vw, 2.7rem); line-height: 1.05; } .invite p { font-size: 1.15rem; line-height: 1.45; } .invite li { display: flex; align-items: center; gap: .9rem; padding: .7rem 0; font-weight: 700; line-height: 1.25; } .invite li + li { border-top: 1px solid #ffffff2b; } .invite .icon { color: var(--k-gold); } .in { color: var(--k-cream); font-weight: 700; }
.more { max-width: 780px; margin: 1.8rem auto 0; padding: 0 .3rem; } .more h2 { font-size: 1.35rem; margin-bottom: .7rem; }
.next { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 1rem; align-items: center; color: inherit; text-decoration: none; } .next img { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .6rem; } .next b { display: block; font-size: 1.25rem; line-height: 1.15; } .next span { color: var(--t-act); font-weight: 700; }
@media (max-width: 1120px) { .invite, .more { margin-left: 12px; margin-right: 12px; } } @media (max-width: 800px) { .sheet { margin-left: 12px; margin-right: 12px; } } @media (min-width: 800px) { .invite { grid-template-columns: minmax(0, 6fr) minmax(0, 5fr); align-items: center; } }
@media print { .bar, .invite, .more, .share { display: none; } }
</style>

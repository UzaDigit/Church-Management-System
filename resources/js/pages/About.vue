<script setup>
import { computed, ref } from 'vue';
import { crop } from '../picture';
import AuthLayout from '../layouts/AuthLayout.vue';
import Icon from '../components/Icon.vue';
import HelpLine from '../components/HelpLine.vue';
import { act, me, say, usePage } from '../store';
import { t } from '../i18n';
/** Who KDTC is. The words are config/info.php, or the administrator's own. */
const page = usePage('public/info', {});
const x = computed(() => page.data.info);
// An administrator changes the photo right here; visitors do not see the buttons.
const admin = computed(() => me.value?.role === 'admin'); const busy = ref(false);
const choose = async (e) => { const file = e.target.files[0]; e.target.value = ''; if (!file) return; busy.value = true; try { const x = await crop(file, 720, 900); if (x) { await act('POST', 'settings/founder-photo', { image: x }); await page.reload(); } } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); } finally { busy.value = false; } };
const remove = async () => { await act('POST', 'settings/founder-photo', { image: null }); await page.reload(); };
const words = () => t(`Shalom KDTC, our church/organisation requests a training.\nTopic: \nName of the church/organisation: \nPlace: \nNumber of people: \nDate: `, `Shalom KDTC, kanisa/taasisi yetu inaomba mafunzo.\nMada: \nJina la kanisa/taasisi: \nMahali: \nIdadi ya watu: \nTarehe: `);
const w = (o) => (o ? t(o.en, o.sw) : '');
/** Text pasted from elsewhere may carry **bold**, *italic* and # headings: shown as such, and marks without a partner are dropped. */
const pieces = (text) => text.split(/(\*\*[^*]+\*\*|\*[^*\n]+\*)/).filter(Boolean).map((x) => (/^\*\*[^*]+\*\*$/.test(x) ? { is: 'strong', text: x.slice(2, -2) } : /^\*[^*]+\*$/.test(x) ? { is: 'em', text: x.slice(1, -1) } : { is: 'span', text: x.replace(/\*+/g, '') }));
/** A short first line is the title of the story. The first paragraph stands beside the photo; the others go under it, and a short one alone is a saying. */
const story = computed(() => {
    const parts = w(x.value.story).replace(/\r/g, '').split(/\n\s*\n/).map((p) => p.trim()).filter(Boolean);
    const lines = (parts[0] ?? '').split('\n'); const titled = lines[0].startsWith('#') || (lines.length > 1 && lines[0].length < 110 && !/[.:,]$/.test(lines[0]));
    const title = titled ? lines.shift().replace(/^#+\s*/, '').replace(/\*+/g, '') : ''; parts[0] = lines.join('\n').trim();
    const [first = '', ...rest] = parts.filter(Boolean);
    return { title, first: pieces(first), rest: rest.map((p) => ({ kind: /^#/.test(p) ? 'h3' : p.length < 100 ? 'blockquote' : 'p', words: pieces(p.replace(/^#+\s*/, '')) })) };
});
</script>

<template>
    <AuthLayout :width="1080"><p v-if="page.problem" class="text-danger">{{ page.problem }}</p><div v-if="page.ready" class="about">
        <section class="top"><div><h1>{{ t('Our story', 'Hadithi Yetu') }}</h1><p v-if="story.title" class="title">{{ story.title }}</p><p class="words lead-in"><component :is="b.is" v-for="(b, k) in story.first" :key="k">{{ b.text }}</component></p><blockquote>{{ w(x.verse) }}</blockquote></div>
            <figure><img v-if="page.data.photo" :src="page.data.photo" :alt="x.founder.name"><div v-else-if="admin" class="empty">{{ t('No photo yet', 'Bado hakuna picha') }}</div><div v-if="admin" class="d-flex flex-wrap gap-2 mt-3"><label class="btn btn-sm btn-primary" :class="{ disabled: busy }">{{ page.data.photo ? t('Change photo', 'Badili picha') : t('Add photo', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="page.data.photo_own" type="button" class="btn btn-sm btn-outline-danger" @click="remove">{{ t('Remove', 'Ondoa') }}</button><RouterLink class="btn btn-sm btn-outline-primary" to="/app/site">{{ t('Change the words', 'Badili maneno') }}</RouterLink></div><figcaption><b>{{ x.founder.name }}</b>{{ w(x.founder.title) }}</figcaption></figure><div v-if="story.rest.length" class="rest" :class="{ one: story.rest.length === 1 }"><component :is="p.kind" v-for="(p, n) in story.rest" :key="n" class="words"><component :is="b.is" v-for="(b, k) in p.words" :key="k">{{ b.text }}</component></component></div></section>
        <section class="mission"><h2>{{ t('Our mission', 'Utume wetu') }}</h2><p>{{ w(x.mission) }}</p></section>
        <section v-if="x.approach.length"><h2>{{ t('How we do it', 'Jinsi tunavyofanya') }}</h2><p class="belief">{{ w(x.belief) }}</p><div class="three"><div v-for="(i, n) in x.approach" :key="n"><h3>{{ w(i.name) }}</h3><p>{{ w(i.text) }}</p></div></div></section>
        <section v-if="x.work.length" class="work"><h2>{{ t('What we do', 'Tunachofanya') }}</h2><ul><li v-for="(i, n) in x.work" :key="n"><Icon :name="i.icon" :size="30" /><div><h3>{{ w(i.name) }}</h3><p>{{ w(i.text) }}</p></div></li></ul></section>
        <section v-if="x.training.length" id="training"><h2>{{ t('Areas of training', 'Maeneo ya mafunzo') }}</h2><p class="belief">{{ w(x.when) }}</p>
            <ul class="topics"><li v-for="(i, n) in x.training" :key="n"><span class="mark"><Icon :name="i.icon" :size="26" /></span><h3>{{ w(i.name) }}</h3><p>{{ w(i.text) }}</p><RouterLink :to="`/partner?topic=${n}`">{{ t('Request this topic', 'Omba mada hii') }} <span aria-hidden="true">→</span></RouterLink></li></ul>
            <div class="request"><div><h3>{{ t('Request a training for your church or organisation', 'Omba mafunzo kwa kanisa au taasisi yako') }}</h3><p>{{ t('For churches and faith-based organisations only. Tell us the topic, the date and the number of people.', 'Kwa makanisa na taasisi za kidini pekee. Tuambie mada, tarehe na idadi ya watu.') }}</p><p class="mt-2">{{ t('Are you an individual?', 'Je, wewe ni mtu binafsi?') }} <RouterLink :to="me ? '/app/classes' : '/register'">{{ t('Join KDTC and take our classes', 'Jiunge na KDTC usome madarasa yetu') }}</RouterLink></p></div><div class="ways"><RouterLink class="btn btn-gold btn-lg wide" to="/partner?topic=">{{ t('Fill in the request form', 'Jaza fomu ya maombi') }}</RouterLink><HelpLine topic="classes" label="" :words="words()" /><RouterLink class="cal" to="/#programmes"><Icon name="calendar" /> {{ t('See our calendar', 'Tazama kalenda yetu') }}</RouterLink></div></div></section>
        <section v-if="!me" class="join"><h2>{{ t('Ready to begin?', 'Uko tayari kuanza?') }}</h2><RouterLink class="btn btn-gold btn-lg" to="/register">{{ t('Become a member', 'Jiunge uwe mwanachama') }}</RouterLink></section>
    </div></AuthLayout>
</template>

<style scoped>
.about { display: grid; gap: clamp(2.2rem, 5vw, 3.6rem); padding: 1rem 0 2rem; } h1 { font-size: clamp(38px, 5vw, 58px); } h2 { font-size: clamp(28px, 3.6vw, 38px); margin-bottom: .8rem; } p { font-size: 1.1rem; }
.top { display: grid; gap: 1.6rem; } .lead-in { font-size: clamp(1.2rem, 1.8vw, 1.35rem); line-height: 1.5; margin-bottom: 1.4rem; } .title { font-size: clamp(1.2rem, 2vw, 1.45rem); font-weight: 800; line-height: 1.25; color: var(--t-act); margin-bottom: .9rem; } .rest { display: grid; gap: 1rem; } .rest p { margin: 0; font-size: 1.15rem; line-height: 1.6; } figure { margin: 0; } figure img { width: 100%; border-radius: .8rem; display: block; } .empty { aspect-ratio: 4 / 5; border: 2px dashed #8FB5AF; border-radius: .8rem; display: flex; align-items: center; justify-content: center; color: var(--t-dim); } figcaption { padding: .8rem 0; color: var(--t-dim); } figcaption b { display: block; font-size: 1.35rem; color: var(--t-deep); line-height: 1.2; } blockquote { margin: 0; border-left: 4px solid var(--k-gold); padding-left: 1rem; font-size: 1.2rem; font-weight: 700; }
.mission { background: var(--k-teal); color: var(--k-cream); border-radius: .8rem; padding: clamp(1.4rem, 4vw, 2.6rem); } .mission p { font-size: clamp(1.35rem, 3vw, 1.9rem); line-height: 1.3; margin: 0; } .mission h2 { color: var(--k-gold); font-size: 1.3rem; }
.belief { max-width: 44em; } .three { display: grid; gap: 1.2rem 2rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); } .three > div { border-top: 3px solid var(--k-gold); padding-top: .8rem; } h3 { font-size: 1.35rem; }
ul { list-style: none; margin: 0; padding: 0; } h3 { margin-bottom: .25rem; } .work { background: var(--c-soft); border-radius: .9rem; padding: clamp(1.3rem, 4vw, 2.4rem); } .work ul { display: grid; gap: 1.6rem 2.2rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 270px), 1fr)); } .work li { display: flex; gap: 1rem; } .work li > .icon { color: var(--t-act); margin-top: .1rem; } .work p, .topics p { margin: 0; font-size: 1.05rem; line-height: 1.45; } .work h3, .topics h3 { font-size: 1.25rem; }
.topics { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 290px), 1fr)); } .topics li { display: flex; flex-direction: column; background: var(--c-card); border-radius: .8rem; padding: 1.25rem; } .mark { width: 52px; height: 52px; border-radius: 50%; display: grid; place-items: center; background: var(--k-gold); color: var(--k-ink); margin-bottom: .8rem; } .topics a { margin-top: auto; padding-top: .9rem; display: inline-flex; align-items: center; gap: .5rem; font-weight: 800; color: var(--t-act); }
.request { margin-top: 1.2rem; display: grid; gap: 1.1rem 2.5rem; background: var(--k-teal); color: var(--k-cream); border-radius: .9rem; padding: clamp(1.3rem, 4vw, 2.2rem); } .request h3 { font-size: clamp(1.5rem, 3vw, 2rem); } .request p { margin: 0; } .request p a { color: var(--k-gold); font-weight: 700; } .ways { display: grid; gap: .9rem; align-content: center; } .cal { color: var(--k-cream); display: inline-flex; align-items: center; gap: .5rem; font-weight: 700; } .request :deep(.help .call) { background: #3b6b72; } .request :deep(.help b:empty) { display: none; } .request :deep(.help a) { min-height: 46px; } @media (min-width: 800px) { .request { grid-template-columns: minmax(0, 1fr) auto; align-items: center; } }
@media (min-width: 640px) { .top { grid-template-columns: minmax(0, 7fr) minmax(0, 4fr); gap: 1.8rem clamp(1.8rem, 4vw, 3.5rem); align-items: center; } .rest { grid-column: 1 / -1; border-top: 3px solid var(--k-gold); padding-top: 1.5rem; } .rest:not(.one) { display: block; columns: 2; column-gap: 3.5rem; } .rest:not(.one) > * { margin-bottom: 1.1rem; } .rest p { orphans: 3; widows: 3; } .rest blockquote { break-inside: avoid; } }
</style>

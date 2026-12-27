<script setup>
import { computed, ref } from 'vue';
import { crop } from '../picture';
import AuthLayout from '../layouts/AuthLayout.vue';
import Icon from '../components/Icon.vue';
import HelpLine from '../components/HelpLine.vue';
import { act, me, say, store, usePage } from '../store';
import { t } from '../i18n';
/** Who KDTC is. The words are config/info.php, or the administrator's own. */
const page = usePage('public/info', {});
const x = computed(() => page.data.info);
// An administrator changes the photo right here; visitors do not see the buttons.
const admin = computed(() => me.value?.role === 'admin'); const busy = ref(false);
const choose = async (e) => { const file = e.target.files[0]; e.target.value = ''; if (!file) return; busy.value = true; try { const x = await crop(file, 720, 900); if (x) { await act('POST', 'settings/founder-photo', { image: x }); await page.reload(); } } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); } finally { busy.value = false; } };
const remove = async () => { await act('POST', 'settings/founder-photo', { image: null }); await page.reload(); };
// WhatsApp of whoever answers about classes, or KDTC's own.
const chat = computed(() => { const c = store.state.public.contact; return c.lines.find((l) => l.topic === 'classes' && l.whatsapp)?.phone ?? c.whatsapp; });
const request = (topic) => t(`Shalom KDTC, our church/organisation requests a training.\nTopic: ${topic}\nName of the church/organisation: \nPlace: \nNumber of people: \nDate: `, `Shalom KDTC, kanisa/taasisi yetu inaomba mafunzo.\nMada: ${topic}\nJina la kanisa/taasisi: \nMahali: \nIdadi ya watu: \nTarehe: `);
const ask = (topic) => `https://wa.me/${chat.value.replace(/\D/g, '')}?text=${encodeURIComponent(request(topic))}`;
const w = (o) => (o ? t(o.en, o.sw) : '');
</script>

<template>
    <AuthLayout :width="1080"><p v-if="page.problem" class="text-danger">{{ page.problem }}</p><div v-if="page.ready" class="about">
        <section class="top"><div><h1>{{ t('Our story', 'Hadithi Yetu') }}</h1><p class="words lead-in">{{ w(x.story) }}</p></div>
            <figure><img v-if="page.data.photo" :src="page.data.photo" :alt="x.founder.name"><div v-else-if="admin" class="empty">{{ t('No photo yet', 'Bado hakuna picha') }}</div><div v-if="admin" class="d-flex flex-wrap gap-2 mt-3"><label class="btn btn-sm btn-primary" :class="{ disabled: busy }">{{ page.data.photo ? t('Change photo', 'Badili picha') : t('Add photo', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="page.data.photo_own" type="button" class="btn btn-sm btn-outline-danger" @click="remove">{{ t('Remove', 'Ondoa') }}</button><RouterLink class="btn btn-sm btn-outline-primary" to="/app/site">{{ t('Change the words', 'Badili maneno') }}</RouterLink></div><figcaption><b>{{ x.founder.name }}</b>{{ w(x.founder.title) }}</figcaption><blockquote>{{ w(x.verse) }}</blockquote></figure></section>
        <section class="mission"><h2>{{ t('Our mission', 'Utume wetu') }}</h2><p>{{ w(x.mission) }}</p></section>
        <section v-if="x.approach.length"><h2>{{ t('How we do it', 'Jinsi tunavyofanya') }}</h2><p class="belief">{{ w(x.belief) }}</p><div class="three"><div v-for="(i, n) in x.approach" :key="n"><h3>{{ w(i.name) }}</h3><p>{{ w(i.text) }}</p></div></div></section>
        <section v-if="x.work.length" class="work"><h2>{{ t('What we do', 'Tunachofanya') }}</h2><ul><li v-for="(i, n) in x.work" :key="n"><Icon :name="i.icon" :size="30" /><div><h3>{{ w(i.name) }}</h3><p>{{ w(i.text) }}</p></div></li></ul></section>
        <section v-if="x.training.length" id="training"><h2>{{ t('Areas of training', 'Maeneo ya mafunzo') }}</h2><p class="belief">{{ w(x.when) }}</p>
            <ul class="topics"><li v-for="(i, n) in x.training" :key="n"><span class="mark"><Icon :name="i.icon" :size="26" /></span><h3>{{ w(i.name) }}</h3><p>{{ w(i.text) }}</p><a v-if="chat" :href="ask(w(i.name))" target="_blank" rel="noopener"><Icon name="whatsapp" /> {{ t('Ask for this topic', 'Omba mada hii') }}</a></li></ul>
            <div class="request"><div><h3>{{ t('Request a training for your church or organisation', 'Omba mafunzo kwa kanisa au taasisi yako') }}</h3><p>{{ t('For churches and faith-based organisations only. Tell us the topic, the date and the number of people.', 'Kwa makanisa na taasisi za kidini pekee. Tuambie mada, tarehe na idadi ya watu.') }}</p><p class="mt-2">{{ t('Are you an individual?', 'Je, wewe ni mtu binafsi?') }} <RouterLink :to="me ? '/app/classes' : '/register'">{{ t('Join KDTC and take our classes', 'Jiunge na KDTC usome madarasa yetu') }}</RouterLink></p></div><div class="ways"><HelpLine topic="classes" label="" :words="request('')" /><RouterLink class="cal" to="/#programmes"><Icon name="calendar" /> {{ t('See our calendar', 'Tazama kalenda yetu') }}</RouterLink></div></div></section>
        <section v-if="!me" class="join"><h2>{{ t('Ready to begin?', 'Uko tayari kuanza?') }}</h2><RouterLink class="btn btn-gold btn-lg" to="/register">{{ t('Become a member', 'Jiunge uwe mwanachama') }}</RouterLink></section>
    </div></AuthLayout>
</template>

<style scoped>
.about { display: grid; gap: clamp(2.2rem, 5vw, 3.6rem); padding: 1rem 0 2rem; } h1 { font-size: clamp(38px, 5vw, 58px); } h2 { font-size: clamp(28px, 3.6vw, 38px); margin-bottom: .8rem; } p { font-size: 1.1rem; }
.lead-in { font-size: 1.2rem; line-height: 1.55; } figure { margin: 0; } figure img { width: 100%; border-radius: .8rem; display: block; } .empty { aspect-ratio: 4 / 5; border: 2px dashed #8FB5AF; border-radius: .8rem; display: flex; align-items: center; justify-content: center; color: #4B656C; } figcaption { padding: .8rem 0; color: #4B656C; } figcaption b { display: block; font-size: 1.35rem; color: var(--k-deep); line-height: 1.2; } blockquote { margin: 0; border-left: 4px solid var(--k-gold); padding-left: 1rem; font-size: 1.2rem; font-weight: 700; }
.mission { background: var(--k-teal); color: var(--k-cream); border-radius: .8rem; padding: clamp(1.4rem, 4vw, 2.6rem); } .mission p { font-size: clamp(1.35rem, 3vw, 1.9rem); line-height: 1.3; margin: 0; } .mission h2 { color: var(--k-gold); font-size: 1.3rem; }
.belief { max-width: 44em; } .three { display: grid; gap: 1.2rem 2rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); } .three > div { border-top: 3px solid var(--k-gold); padding-top: .8rem; } h3 { font-size: 1.35rem; }
ul { list-style: none; margin: 0; padding: 0; } h3 { margin-bottom: .25rem; } .work { background: #e0e8de; border-radius: .9rem; padding: clamp(1.3rem, 4vw, 2.4rem); } .work ul { display: grid; gap: 1.6rem 2.2rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 270px), 1fr)); } .work li { display: flex; gap: 1rem; } .work li > .icon { color: var(--k-act); margin-top: .1rem; } .work p, .topics p { margin: 0; font-size: 1.05rem; line-height: 1.45; } .work h3, .topics h3 { font-size: 1.25rem; }
.topics { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 290px), 1fr)); } .topics li { display: flex; flex-direction: column; background: #fffefa; border-radius: .8rem; padding: 1.25rem; } .mark { width: 52px; height: 52px; border-radius: 50%; display: grid; place-items: center; background: var(--k-gold); color: var(--k-deep); margin-bottom: .8rem; } .topics a { margin-top: auto; padding-top: .9rem; display: inline-flex; align-items: center; gap: .5rem; font-weight: 800; color: #0f7a45; }
.request { margin-top: 1.2rem; display: grid; gap: 1.1rem 2.5rem; background: var(--k-teal); color: var(--k-cream); border-radius: .9rem; padding: clamp(1.3rem, 4vw, 2.2rem); } .request h3 { font-size: clamp(1.5rem, 3vw, 2rem); } .request p { margin: 0; } .request p a { color: var(--k-gold); font-weight: 700; } .ways { display: grid; gap: .9rem; justify-items: start; align-content: center; } .cal { color: var(--k-cream); display: inline-flex; align-items: center; gap: .5rem; font-weight: 700; } .request :deep(.help .call) { background: var(--k-gold); color: var(--k-deep); } .request :deep(.help b:empty) { display: none; } .request :deep(.help a) { min-height: 50px; padding: .5rem 1.3rem; border-radius: 25px; font-size: 1.1rem; } @media (min-width: 800px) { .request { grid-template-columns: minmax(0, 1fr) auto; align-items: center; } }
@media (min-width: 900px) { .top { display: grid; grid-template-columns: minmax(0, 7fr) minmax(0, 4fr); gap: 3.5rem; align-items: start; } }
</style>

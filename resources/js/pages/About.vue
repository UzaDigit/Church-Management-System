<script setup>
import { computed, ref } from 'vue';
import { crop } from '../picture';
import AuthLayout from '../layouts/AuthLayout.vue';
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
const w = (o) => (o ? t(o.en, o.sw) : '');
</script>

<template>
    <AuthLayout :width="1080"><p v-if="page.problem" class="text-danger">{{ page.problem }}</p><div v-if="page.ready" class="about">
        <section class="top"><div><h1>{{ t('Our story', 'Habari yetu') }}</h1><p class="words lead-in">{{ w(x.story) }}</p></div>
            <figure><img v-if="page.data.photo" :src="page.data.photo" :alt="x.founder.name"><div v-else-if="admin" class="empty">{{ t('No photo yet', 'Bado hakuna picha') }}</div><div v-if="admin" class="d-flex flex-wrap gap-2 mt-3"><label class="btn btn-sm btn-primary" :class="{ disabled: busy }">{{ page.data.photo ? t('Change photo', 'Badili picha') : t('Add photo', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="page.data.photo_own" type="button" class="btn btn-sm btn-outline-danger" @click="remove">{{ t('Remove', 'Ondoa') }}</button><RouterLink class="btn btn-sm btn-outline-primary" to="/app/site">{{ t('Change the words', 'Badili maneno') }}</RouterLink></div><figcaption><b>{{ x.founder.name }}</b>{{ w(x.founder.title) }}</figcaption><blockquote>{{ w(x.verse) }}</blockquote></figure></section>
        <section class="mission"><h2>{{ t('Our mission', 'Utume wetu') }}</h2><p>{{ w(x.mission) }}</p></section>
        <section v-if="x.approach.length"><h2>{{ t('How we do it', 'Jinsi tunavyofanya') }}</h2><p class="belief">{{ w(x.belief) }}</p><div class="three"><div v-for="(i, n) in x.approach" :key="n"><h3>{{ w(i.name) }}</h3><p>{{ w(i.text) }}</p></div></div></section>
        <section v-if="x.work.length"><h2>{{ t('What we do', 'Tunachofanya') }}</h2><dl><div v-for="(i, n) in x.work" :key="n"><dt>{{ w(i.name) }}</dt><dd>{{ w(i.text) }}</dd></div></dl></section>
        <section v-if="x.training.length" id="training"><h2>{{ t('Areas of training', 'Maeneo ya mafunzo') }}</h2><p class="belief">{{ w(x.when) }}</p><dl><div v-for="(i, n) in x.training" :key="n"><dt>{{ w(i.name) }}</dt><dd>{{ w(i.text) }}</dd></div></dl><p class="mt-3 mb-0"><RouterLink to="/#programmes">{{ t('See our calendar', 'Tazama kalenda yetu') }}</RouterLink></p><HelpLine topic="classes" :label="t('To ask for a training:', 'Kuomba mafunzo:')" :words="t('Shalom KDTC, I would like to ask for a training. Topic: ', 'Shalom KDTC, naomba mafunzo. Mada: ')" /></section>
        <section v-if="!me" class="join"><h2>{{ t('Ready to begin?', 'Uko tayari kuanza?') }}</h2><RouterLink class="btn btn-gold btn-lg" to="/register">{{ t('Become a member', 'Jiunge uwe mwanachama') }}</RouterLink></section>
    </div></AuthLayout>
</template>

<style scoped>
.about { display: grid; gap: clamp(2.2rem, 5vw, 3.6rem); padding: 1rem 0 2rem; } h1 { font-size: clamp(38px, 5vw, 58px); } h2 { font-size: clamp(28px, 3.6vw, 38px); margin-bottom: .8rem; } p { font-size: 1.1rem; }
.lead-in { font-size: 1.2rem; line-height: 1.55; } figure { margin: 0; } figure img { width: 100%; border-radius: .8rem; display: block; } .empty { aspect-ratio: 4 / 5; border: 2px dashed #8FB5AF; border-radius: .8rem; display: flex; align-items: center; justify-content: center; color: #4B656C; } figcaption { padding: .8rem 0; color: #4B656C; } figcaption b { display: block; font-size: 1.35rem; color: var(--k-deep); line-height: 1.2; } blockquote { margin: 0; border-left: 4px solid var(--k-gold); padding-left: 1rem; font-size: 1.2rem; font-weight: 700; }
.mission { background: var(--k-teal); color: var(--k-cream); border-radius: .8rem; padding: clamp(1.4rem, 4vw, 2.6rem); } .mission p { font-size: clamp(1.35rem, 3vw, 1.9rem); line-height: 1.3; margin: 0; } .mission h2 { color: var(--k-gold); font-size: 1.3rem; }
.belief { max-width: 44em; } .three { display: grid; gap: 1.2rem 2rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); } .three > div { border-top: 3px solid var(--k-gold); padding-top: .8rem; } h3 { font-size: 1.35rem; }
dl { display: grid; gap: 0 2.5rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); margin: 0; } dl > div { border-top: 1px solid var(--bs-border-color); padding: .9rem 0; } dt { font-size: 1.15rem; } dd { margin: 0; }
@media (min-width: 900px) { .top { display: grid; grid-template-columns: minmax(0, 7fr) minmax(0, 4fr); gap: 3.5rem; align-items: start; } }
</style>

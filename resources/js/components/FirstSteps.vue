<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { canAlert, hasAlerts } from '../chat';
import { me, store } from '../store';
import { t } from '../i18n';
import InstallApp from './InstallApp.vue';
import PhoneAlerts from './PhoneAlerts.vue';
/** The first things a member does, ticked off as they are done. It goes away when all are done, or for two weeks when closed. */
const props = defineProps({ details: Boolean });   // details: they are complete
const KEY = `kdtc-steps-${me.value.id}`; const hidden = ref(false);
try { hidden.value = Number(localStorage.getItem(KEY)) > Date.now(); } catch { /* private mode */ }
const later = () => { hidden.value = true; try { localStorage.setItem(KEY, Date.now() + 14 * 864e5); } catch { /* private mode */ } };
const iphone = /iphone|ipad/i.test(navigator.userAgent); const app = ref(matchMedia('(display-mode: standalone)').matches || !!navigator.standalone);
const can = ref(!!window.kdtcInstall); const alerts = ref(null); const installed = () => { app.value = true; }; const may = () => { can.value = !!window.kdtcInstall; };
onMounted(async () => { addEventListener('appinstalled', installed); addEventListener('kdtc-install', may); alerts.value = canAlert() ? await hasAlerts().catch(() => false) : null; });
onBeforeUnmount(() => { removeEventListener('appinstalled', installed); removeEventListener('kdtc-install', may); });
const steps = computed(() => [
    { key: 'details', done: props.details, name: t('Complete your details', 'Kamilisha taarifa zako'), why: t('Two minutes, so that KDTC can serve you better.', 'Dakika mbili tu, ili KDTC ikuhudumie vizuri zaidi.'), to: { name: 'profile', hash: '#about' }, act: t('Fill in', 'Jaza') },
    // Only where this browser can do it. An iPhone gives notices only to an installed app.
    (app.value || can.value || iphone) && { key: 'app', done: app.value, name: t('Put KDTC on your phone', 'Weka KDTC kwenye simu yako'), why: t('It opens with one press, like other apps.', 'Itafunguka kwa kubonyeza mara moja, kama app nyingine.') },
    alerts.value !== null && { key: 'alerts', done: alerts.value, name: t('Turn on notices', 'Washa taarifa'), why: t('Your phone rings for messages, classes and reminders.', 'Simu italia kwa ujumbe, madarasa na vikumbusho.') },
    { key: 'class', done: store.state.my_classes.length > 0 || me.value.weeks_completed > 0, name: t('Join a class', 'Jiunge na darasa'), why: t('Learn step by step, and finish with a certificate.', 'Jifunze hatua kwa hatua, na umalize kwa cheti.'), to: { name: 'classes' }, act: t('See the classes', 'Ona madarasa') },
].filter(Boolean));
const all = ref(false); const left = computed(() => steps.value.filter((s) => !s.done).length); const now = computed(() => steps.value.find((s) => !s.done)?.key);
</script>

<template>
    <section v-if="left && !hidden" class="card steps" :aria-label="t('First steps', 'Hatua za kuanza')"><div class="card-body"><div class="d-flex justify-content-between align-items-start gap-2"><div><h2 class="card-title mb-0">{{ left === steps.length ? t('Welcome to KDTC. Start here', 'Karibu KDTC. Anza hapa') : t('Your first steps', 'Hatua zako za kuanza') }}</h2><div>{{ t(`${steps.length - left} of ${steps.length} done`, `Umemaliza ${steps.length - left} kati ya ${steps.length}`) }}</div></div><button type="button" class="btn btn-link p-1" @click="later">{{ t('Later', 'Baadaye') }}</button></div>
        <ol><li v-for="(s, i) in steps" v-show="all || s.key === now" :key="s.key" :class="{ done: s.done, now: s.key === now }"><span class="dot" aria-hidden="true">{{ s.done ? '✓' : i + 1 }}</span><div class="flex-grow-1"><b>{{ s.name }}</b><span v-if="s.done" class="visually-hidden"> {{ t('(done)', '(imekamilika)') }}</span><small v-if="!s.done">{{ s.why }}</small></div>
            <template v-if="!s.done"><RouterLink v-if="s.to" class="btn btn-sm" :class="s.key === now ? 'btn-primary' : 'btn-outline-primary'" :to="s.to">{{ s.act }}</RouterLink><InstallApp v-else-if="s.key === 'app'" v-slot="{ install }"><button type="button" class="btn btn-sm" :class="s.key === now ? 'btn-primary' : 'btn-outline-primary'" @click="install">{{ t('Install', 'Weka') }}</button></InstallApp><PhoneAlerts v-else bare @on="alerts = true" /></template></li></ol><button v-if="steps.length > 1" type="button" class="btn btn-link p-0 mt-1" :aria-expanded="all" @click="all = !all">{{ all ? t('Show less', 'Onyesha pungufu') : t('Show all the steps', 'Onyesha hatua zote') }}</button></div></section>
</template>

<style scoped>
.steps { border: 2px solid var(--k-gold); } ol { list-style: none; margin: .4rem 0 0; padding: 0; } li { display: flex; align-items: center; gap: .85rem; padding: .7rem 0; line-height: 1.3; } li + li { border-top: 1px solid var(--bs-border-color); } li :deep(.btn) { flex: none; white-space: nowrap; } small { display: block; color: var(--t-dim); }
.dot { flex: none; display: grid; place-items: center; width: 34px; height: 34px; border-radius: 50%; border: 2px solid var(--c-line); font-weight: 800; } .now .dot { background: var(--k-gold); border-color: var(--k-gold); color: var(--k-ink); } .done .dot { background: var(--c-ok); border-color: transparent; color: var(--t-act); } .done b { color: var(--t-dim); font-weight: 600; }
</style>

<script setup>
import { watch } from 'vue';
import { useRouter } from 'vue-router';
import { act, load, me, store } from './store';
import { t } from './i18n';
import CropBox from './components/CropBox.vue';

const router = useRouter();
// Signing in or out moves to the right screen.
watch(() => me.value?.id, (id, before) => {
    // Back to the page of the link that was opened, if there was one.
    let next = null; try { next = sessionStorage.getItem('kdtc-next'); sessionStorage.removeItem('kdtc-next'); } catch { /* private mode */ }
    if (id && !before) router.push(next?.startsWith('/app/') && me.value.status === 'active' ? next : me.value.can.admin ? { name: 'overview' } : { name: 'home' });
    // Signed up on the public page, then logged in.
    let wanted = null; try { wanted = sessionStorage.getItem('kdtc-programme'); sessionStorage.removeItem('kdtc-programme'); } catch { /* private mode */ }
    if (id && !before && wanted && me.value.status === 'active') act('POST', `activities/${Number(wanted)}/going`, { going: true });
    if (!id && before) router.push('/');
});
const answer = (yes) => { store.question.resolve(yes); store.question = null; };
const retry = () => load().catch(() => {});
</script>

<template>
    <div v-if="!store.state" class="container py-5 text-center">
        <img src="/logo.png" alt="KDTC" width="110" class="mb-3">
        <p>{{ t('Could not reach KDTC. Check your internet.', 'Hatujaweza kuunganisha KDTC. Kagua intaneti.') }}</p>
        <button class="btn btn-primary" @click="retry">{{ t('Try again', 'Jaribu tena') }}</button>
    </div>
    <template v-else>
        <div v-if="store.state.test_site" class="demo-bar text-center small py-1 px-3 d-print-none" style="background: var(--k-gold); color: var(--k-ink)">
            {{ t('TEST SITE, for checking changes. The real site is www.kdtc.or.tz', 'TOVUTI YA MAJARIBIO, ya kukagua mabadiliko. Tovuti halisi ni www.kdtc.or.tz') }}
        </div>
        <div v-if="store.state.demo" class="demo-bar text-center small py-1 px-3 d-print-none" style="background: var(--k-gold); color: var(--k-ink)">
            {{ t('Demo with sample people and amounts. Do not enter real details.', 'Mfumo wa majaribio wenye watu na kiasi cha mfano. Usiweke taarifa halisi.') }}
        </div>
        <div v-if="store.reading" class="reading" role="status"><span class="visually-hidden">{{ t('Loading', 'Inapakia') }}</span></div>
        <RouterView />
    </template>

    <AppModal v-if="store.question" :title="store.question.text" @close="answer(false)">
        <div class="d-flex gap-2">
            <button class="btn btn-outline-danger" @click="answer(true)">{{ t('Yes', 'Ndiyo') }}</button>
            <button class="btn btn-outline-primary" @click="answer(false)">{{ t('No', 'Hapana') }}</button>
        </div>
    </AppModal>
    <CropBox v-if="store.crop" :job="store.crop" />
    <div v-if="store.toast" class="toast-note" role="status">{{ store.toast }}</div>
</template>

<style>
.toast-note { position: fixed; left: 50%; bottom: 84px; transform: translateX(-50%); z-index: 2000; width: max-content; max-width: 92vw; padding: .7rem 1.1rem; border-radius: .6rem; background: var(--k-deep); color: var(--k-cream); border: 1px solid var(--k-gold); font-weight: 700; }
</style>

<script setup>
import { leave } from '../leave';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { can, me } from '../store';
import AskAgain from '../components/AskAgain.vue';
import { t } from '../i18n';
import { useMenu } from '../menu';
import { MENU_ICONS } from '../menuIcons';
import SideMenu from '../components/SideMenu.vue';
import MeetingBar from '../components/MeetingBar.vue';
import Icon from '../components/Icon.vue';
import LangSwitch from '../components/LangSwitch.vue';
import ThemeSwitch from '../components/ThemeSwitch.vue';
import SalvationCard from '../components/SalvationCard.vue';
import HelpLine from '../components/HelpLine.vue';
import PhoneCheck from '../components/PhoneCheck.vue';
import PasswordForm from '../components/PasswordForm.vue';
import PlaceAsk from '../components/PlaceAsk.vue';
import ChatBubbleButton from '../components/chat/ChatBubbleButton.vue';
import SourceView from '../components/SourceView.vue';
import ChatToast from '../components/chat/ChatToast.vue';
import { chat, start, stop } from '../chat';
const route = useRoute();
const menu = ref(false);
// On a wide screen the menu stands beside the page. The three lines hide it and bring it back, and this device remembers.
const saved = () => { try { return localStorage.getItem('kdtc-menu') === 'hidden'; } catch { return false; } };
const away = ref(saved()); const wide = window.matchMedia('(min-width: 992px)');
const lines = () => { if (!wide.matches) { menu.value = true; return; } away.value = !away.value; try { localStorage.setItem('kdtc-menu', away.value ? 'hidden' : 'shown'); } catch { /* not remembered */ } };
watch(() => route.fullPath, () => { menu.value = false; });
watch(menu, (on) => { document.body.style.overflow = on ? 'hidden' : ''; });
// Logging out takes the open menu away with the whole page: let the next page scroll again.
onBeforeUnmount(() => { document.body.style.overflow = ''; document.documentElement.style.removeProperty('--view'); });
const ready = computed(() => me.value?.status === 'active' && !me.value.must_change_password);
// The chat stays connected on every page. It is a screen of its own: it fills the height, and scrolls inside.
watch(ready, (on) => { on ? start() : stop(); }, { immediate: true }); onBeforeUnmount(stop);
const full = computed(() => ready.value && route.name === 'chat');
const router = useRouter(); const bell = () => (route.name === 'notices' ? leave(router) : router.push({ name: 'notices' })); const go = (e) => { if (/^\/app(\/chat(\/\d+)?|\/notices)?$/.test(e.data?.go ?? '')) router.push(e.data.go); }; navigator.serviceWorker?.addEventListener('message', go); onBeforeUnmount(() => navigator.serviceWorker?.removeEventListener('message', go));
// With the keyboard open, only the part above it is left.
const view = window.visualViewport; const size = () => { if (!full.value) return; document.documentElement.style.setProperty('--view', `${view.height - (document.querySelector('.demo-bar')?.offsetHeight ?? 0)}px`); if (view.offsetTop) window.scrollTo(0, 0); }; view?.addEventListener('resize', size); onBeforeUnmount(() => view?.removeEventListener('resize', size)); watch(full, () => view && size(), { immediate: true });
const { pages, unread } = useMenu();
const find = (k) => pages.value.find((i) => i.to === k);
const quick = computed(() => ({ admin: ['overview', 'chat', 'members', 'finance'], treasurer: ['home', 'chat', 'finance', 'expenses'], leader: ['home', 'chat', can.value.attendance && 'attendance', 'activities', 'departments'] }[me.value.role] ?? ['home', 'classes', 'bible-read', 'chat']).map(find).filter(Boolean).slice(0, 4));
const page = ref(null);
// The name of the page on the tab of the browser, in the language of the reader.
watch(() => find(route.name)?.label, (label) => { document.title = label ? `${label} | KDTC` : 'KDTC'; }, { immediate: true });
</script>

<template>
    <div v-if="me" class="shell" :class="{ full, away, talk: full && route.params.id }">
        <a class="skip" href="#content" @click.prevent="page?.focus()">{{ t('Skip to the page', 'Ruka hadi kwenye ukurasa') }}</a>
        <div v-if="menu" class="shade d-lg-none" @click="menu = false"></div>
        <aside class="side" :class="{ open: menu }" @keydown.esc="menu = false"><SideMenu :ready="ready" @close="menu = false" /></aside>
        <div class="work">
            <header class="bar sticky-top"><button type="button" class="top-btn" :aria-label="t('Menu', 'Menyu')" :title="t('Show or hide the menu', 'Onyesha au ficha menyu')" @click="lines"><Icon name="menu" :size="26" /></button><b class="where">{{ find(route.name)?.label }}</b><button v-if="ready" type="button" class="top-btn" :class="{ on: route.name === 'notices' }" :aria-expanded="route.name === 'notices'" :aria-label="route.name === 'notices' ? t('Close the notices', 'Funga taarifa') : t(`Notices, ${unread} new`, `Taarifa, ${unread} mpya`)" :title="t('Notices', 'Taarifa')" @click="bell"><Icon name="bell" :size="21" /><i v-if="unread">{{ unread }}</i></button><ThemeSwitch /><LangSwitch /></header>
            <main id="content" ref="page" tabindex="-1" :class="full ? '' : 'p-3 p-lg-4'">
                <template v-if="me.status === 'pending'"><div class="card"><div class="card-body"><h1 class="h2">{{ t('Your request was received', 'Ombi lako limepokelewa') }}</h1><p class="mb-0">{{ t('An administrator will approve your membership. After that, activities, contributions and testimonies open here.', 'Msimamizi ataidhinisha uanachama wako. Kisha shughuli, michango na shuhuda zitafunguka hapa.') }}</p><HelpLine topic="join" class="mt-3" :words="t('Shalom, I registered and am waiting for approval.', 'Shalom, nimejisajili KDTC na nasubiri kuidhinishwa.')" /></div></div><PhoneCheck class="mt-3" /><SalvationCard v-if="me.about?.saved === 'no'" class="mt-3" /></template>
                <AskAgain v-else-if="me.status === 'declined'" />
                <div v-else-if="me.must_change_password" class="card" style="max-width: 560px"><div class="card-body"><h1 class="h2">{{ t('Choose your own password', 'Chagua nenosiri lako') }}</h1><PasswordForm /></div></div>
                <template v-else><MeetingBar /><RouterView /></template>
            </main>
        </div>
        <SourceView v-if="ready" /><ChatToast /><ChatBubbleButton v-if="ready && !full" class="to-chat d-none d-lg-grid" :label="chat.badge ? t(`Chat, ${chat.badge} new`, `Mazungumzo, ${chat.badge} mpya`) : t('Chat', 'Mazungumzo')" :badge="chat.badge > 99 ? '99+' : chat.badge" @click="router.push({ name: 'chat' })" /><PlaceAsk v-if="ready" />
        <nav v-if="ready" class="tabs d-lg-none"><RouterLink v-for="i in quick" :key="i.to" :to="{ name: i.to }" :class="{ on: route.name === i.to }"><span class="sign"><Icon :svg="MENU_ICONS[i.to]" :size="21" /><i v-if="i.n">{{ i.n }}</i></span>{{ i.short }}</RouterLink></nav>
    </div>
</template>

<style scoped>
.shell { min-height: 100vh; } .work { min-width: 0; } main { max-width: 1240px; margin-inline: auto; width: 100%; padding-bottom: 96px !important; }
.side { position: fixed; inset: 0 auto 0 0; z-index: 1050; width: min(86vw, 340px); background: var(--k-teal); color: var(--k-cream); transform: translateX(-102%); visibility: hidden; transition: transform .22s ease-out, visibility 0s .22s; } .side.open { transform: none; visibility: visible; transition: transform .22s ease-out; box-shadow: 0 0 40px #0008; } .shade { position: fixed; inset: 0; z-index: 1045; background: #0b1c22a8; }
.where { flex: 1; min-width: 0; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; line-height: 1.15; } .bar { display: flex; align-items: center; gap: .6rem; padding: .5rem 1rem; background: var(--k-teal); color: var(--k-cream); font-size: 1.15rem; }
.tabs { position: fixed; inset: auto 0 0; z-index: 1030; display: flex; background: var(--c-card); border-top: 1px solid var(--bs-border-color); } .tabs a { flex: 1; min-width: 0; min-height: 60px; display: flex; flex-direction: column; gap: 3px; align-items: center; justify-content: center; border-top: 3px solid transparent; color: var(--t-dim); font-size: .84rem; line-height: 1; font-weight: 700; text-decoration: none; text-align: center; } .tabs .on { color: var(--t-deep); border-color: var(--k-gold); }
.sign { position: relative; display: block; line-height: 1; } .sign i { position: absolute; left: 60%; top: -7px; font-style: normal; background: var(--k-gold); color: var(--k-ink); border-radius: 10px; min-width: 18px; padding: 2px 5px; font-size: .72rem; line-height: 14px; }
@media (max-width: 479px) { .bar { gap: .45rem; padding: .5rem .75rem; font-size: 1.05rem; } }
@media (min-width: 992px) { .shell { display: grid; grid-template-columns: 268px minmax(0, 1fr); } .side, .side.open { position: sticky; inset: 0 auto auto auto; z-index: 1; width: auto; height: 100vh; transform: none; visibility: visible; transition: none; box-shadow: none; } .away { grid-template-columns: minmax(0, 1fr); } .away .side { display: none; } }
.shell.full { min-height: 0; } .full .work { display: flex; flex-direction: column; height: calc(var(--view, 100dvh) - 61px); min-height: 0; } .full main { flex: 1; min-height: 0; max-width: none; display: flex; flex-direction: column; padding: 0 !important; } .full.talk .work { height: var(--view, 100dvh); } .full.talk .tabs { display: none; } .full .bar { position: static; }
@media (max-width: 991px) { .full.talk .bar { display: none; } } @media (min-width: 992px) { .full .work, .full.talk .work { height: var(--view, 100vh); } }
.to-chat { position: fixed; right: 12px; bottom: 14px; scale: .74; transform-origin: bottom right; z-index: 1030; }
@media print { .side, .bar, .tabs, .to-chat { display: none !important; } .shell { display: block; min-height: 0; } main { padding: 0 !important; } }
</style>

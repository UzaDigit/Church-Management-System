<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Icon from './Icon.vue';
import InstallApp from './InstallApp.vue';
import { act, me } from '../store';
import { t, tr } from '../i18n';
import { useMenu } from '../menu';
import { MENU_ICONS as M } from '../menuIcons';
/** The menu: two parts for those who lead, groups that open and close, a search, and the account at the foot. */
defineProps({ ready: Boolean }); const emit = defineEmits(['close']);
const route = useRoute(); const router = useRouter();
const { groups, pages } = useMenu();
const leads = computed(() => groups.value.some((g) => g.lead));
const zone = ref('mine'); const part = computed(() => groups.value.filter((g) => !!g.lead === (zone.value === 'lead')));
const waiting = (lead) => groups.value.filter((g) => !!g.lead === lead).reduce((sum, g) => sum + g.items.reduce((n, i) => n + i.n, 0), 0);
const ZONES = computed(() => [['mine', t('Mine', 'Yangu'), waiting(false)], ['lead', t('Leadership', 'Uongozi'), waiting(true)]]);
// The pages used most are always in sight. The other groups open when they are pressed, and the one in use is open.
const open = ref({ main: true, work: true }); const flip = (k) => { open.value = { ...open.value, [k]: !open.value[k] }; };
const list = ref(null);
watch(() => route.name, (name) => {
    const g = groups.value.find((x) => x.items.some((i) => i.to === name)); if (!g) return;
    zone.value = g.lead ? 'lead' : 'mine';
    open.value = g.lead ? { ...Object.fromEntries(Object.entries(open.value).filter(([k]) => ['main', 'work', 'faith', 'family', 'serve'].includes(k))), [g.key]: true } : { ...open.value, [g.key]: true };
    nextTick(() => list.value?.querySelector('.on')?.scrollIntoView({ block: 'nearest' }));
}, { immediate: true });
// Changing the part also opens its first page: Home, or Overview (for a leader who is not an administrator, the first page they may open).
const go = (z) => { zone.value = z; const g = part.value[0]; open.value = { ...open.value, [g.key]: true }; nextTick(() => { if (list.value) list.value.scrollTop = 0; }); router.push({ name: g.items[0].to }); emit('close'); };
const q = ref(''); const found = computed(() => { const w = q.value.trim().toLowerCase(); return w ? pages.value.filter((p) => p.label.toLowerCase().includes(w)) : null; });
const first = () => { if (found.value?.[0]) router.push({ name: found.value[0].to }); };
watch(() => route.fullPath, () => { q.value = ''; account.value = false; });
const account = ref(false);
</script>

<template>
    <div class="menu"><div class="top"><img src="/logo.png" alt="" width="42" height="42"><b>KDTC</b><button type="button" class="shut d-lg-none" :aria-label="t('Close the menu', 'Funga menyu')" @click="$emit('close')"><Icon :svg="M.close" :size="20" /></button></div>
        <template v-if="ready">
            <div v-if="leads" class="zones"><button v-for="[k, label, n] in ZONES" :key="k" type="button" :aria-pressed="zone === k && !found" @click="q = ''; go(k)">{{ label }}<i v-if="n">{{ n }}</i></button></div>
            <form class="find" role="search" @submit.prevent="first"><Icon :svg="M.search" /><input v-model="q" type="search" :aria-label="t('Find a page', 'Tafuta ukurasa')" :placeholder="t('Find a page', 'Tafuta ukurasa')"></form>
            <nav ref="list" class="list" :aria-label="t('Menu', 'Menyu')">
                <template v-if="found"><RouterLink v-for="i in found" :key="i.to" class="item" :to="{ name: i.to }" :class="{ on: route.name === i.to }" :aria-current="route.name === i.to ? 'page' : null" exact-active-class="" active-class=""><Icon :svg="M[i.to]" :size="18" /><span>{{ i.label }}</span><i v-if="i.n">{{ i.n }}</i></RouterLink><p v-if="!found.length">{{ t('No page has that name.', 'Hakuna ukurasa wenye jina hilo.') }}</p></template>
                <section v-for="g in part" v-else :key="g.key" class="set"><button v-if="!g.plain" type="button" class="head" :aria-expanded="!!open[g.key]" :aria-controls="`menu-${g.key}`" @click="flip(g.key)"><span>{{ g.label }}</span><i v-if="g.n && !open[g.key]">{{ g.n }}</i><svg viewBox="0 0 12 8" width="11" height="8" aria-hidden="true"><path d="M1 1.5l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" /></svg></button>
                    <div v-show="open[g.key]" :id="`menu-${g.key}`"><RouterLink v-for="i in g.items" :key="i.to" class="item" :to="{ name: i.to }" :class="{ on: route.name === i.to }" :aria-current="route.name === i.to ? 'page' : null" exact-active-class="" active-class=""><Icon :svg="M[i.to]" :size="18" /><span>{{ i.label }}</span><i v-if="i.n">{{ i.n }}</i></RouterLink></div></section></nav>
        </template>
        <div v-else class="list"></div>
        <div class="me"><div v-show="account" id="menu-account" class="mine"><RouterLink v-if="ready" class="item" :to="{ name: 'profile' }" exact-active-class="on" active-class=""><Icon :svg="M.profile" :size="18" /><span>{{ t('My profile', 'Wasifu wangu') }}</span></RouterLink><RouterLink v-if="ready" class="item" :to="{ name: 'guide' }" exact-active-class="on" active-class=""><Icon :svg="M.guide" :size="18" /><span>{{ t('User guide', 'Mwongozo wa matumizi') }}</span></RouterLink><RouterLink class="item" to="/" active-class="" exact-active-class=""><Icon :svg="M.public" :size="18" /><span>{{ t('Public page', 'Ukurasa wa umma') }}</span></RouterLink><InstallApp v-slot="{ install }"><button type="button" class="item" @click="install"><Icon :svg="M.install" :size="18" /><span>{{ t('Install the app', 'Weka app kwenye simu') }}</span></button></InstallApp><button type="button" class="item" @click="act('POST', 'logout')"><Icon :svg="M.logout" :size="18" /><span>{{ t('Log out', 'Toka') }}</span></button></div>
            <button type="button" class="who" :aria-expanded="account" aria-controls="menu-account" @click="account = !account"><Avatar :src="me.photo" :name="me.name" :size="40" /><span><b>{{ me.name }}</b><small>{{ tr(me, 'title') || t('Member', 'Mwanachama') }}</small></span><svg viewBox="0 0 12 8" width="12" height="8" aria-hidden="true"><path d="M1 6.5l5-5 5 5" fill="none" stroke="currentColor" stroke-width="2" /></svg></button></div></div>
</template>

<style scoped>
.menu { height: 100%; display: flex; flex-direction: column; } button { border: 0; background: none; color: inherit; font: inherit; text-align: left; } i { font-style: normal; background: var(--k-gold); color: var(--k-ink); border-radius: 12px; padding: 0 7px; font-size: .8rem; font-weight: 800; line-height: 20px; flex: none; }
.top { display: flex; align-items: center; gap: .65rem; padding: .85rem 1rem .7rem; } .top b { flex: 1; font-size: 1.35rem; font-weight: 900; } .shut { width: 44px; height: 44px; display: grid; place-items: center; border-radius: 50%; background: #ffffff1a; }
.zones { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; margin: 0 .75rem .6rem; padding: 4px; border-radius: .7rem; background: var(--k-deep); } .zones button { display: flex; align-items: center; justify-content: center; gap: .4rem; min-height: 40px; border-radius: .5rem; font-weight: 800; } .zones [aria-pressed='true'] { background: var(--k-gold); color: var(--k-ink); } .zones [aria-pressed='true'] i { background: var(--k-deep); color: #fff; }
.find { position: relative; margin: 0 .75rem .5rem; } .find .icon { position: absolute; left: .75rem; top: 50%; transform: translateY(-50%); color: #a9c6c1; } .find input { width: 100%; min-height: 40px; padding: 0 .6rem 0 2.2rem; border: 1px solid #4d727a; border-radius: .5rem; background: transparent; color: inherit; } .find input::placeholder { color: #a9c6c1; opacity: 1; }
.list { flex: 1; min-height: 0; overflow-y: auto; padding: .1rem .75rem 1rem; scrollbar-width: thin; scrollbar-color: #4d727a transparent; overscroll-behavior: contain; } .list p { padding: .6rem; color: #a9c6c1; }
.set + .set { margin-top: .35rem; padding-top: .35rem; border-top: 1px solid #ffffff1c; } .head { display: flex; align-items: center; gap: .6rem; width: 100%; min-height: 40px; padding: 0 .65rem; border-radius: .5rem; color: #a9c6c1; font-weight: 700; font-size: .95rem; } .head span { flex: 1; } .head:hover { color: var(--k-cream); } .head svg { transition: transform .15s; } .head[aria-expanded='true'] svg { transform: rotate(180deg); }
.item { display: flex; align-items: center; gap: .75rem; width: 100%; min-height: 44px; padding: .3rem .65rem; border-radius: .5rem; color: inherit; text-decoration: none; font-weight: 600; line-height: 1.2; } .item span:not(.icon) { flex: 1; min-width: 0; } .item .icon { color: var(--k-gold); } .item:hover { background: #ffffff14; } .item.on { background: var(--k-gold); color: var(--k-ink); font-weight: 800; } .item.on .icon { color: inherit; } .item.on i { background: var(--k-deep); color: #fff; }
.me { padding: .5rem .75rem calc(.6rem + env(safe-area-inset-bottom)); border-top: 1px solid #ffffff2b; background: var(--k-deep); } .who { display: flex; align-items: center; gap: .7rem; width: 100%; padding: .4rem .5rem; border-radius: .5rem; line-height: 1.2; } .who:hover { background: #ffffff14; } .who > span:not(.avatar) { flex: 1; min-width: 0; } .who b, .who small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .who small { color: #a9c6c1; } .who svg { transition: transform .15s; flex: none; } .who[aria-expanded='true'] svg { transform: rotate(180deg); } .mine { padding-bottom: .4rem; }
@media (min-width: 992px) { .item { min-height: 39px; } .head { min-height: 36px; } }
</style>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { act, ask, me, useForm } from '../../store';
import { t, tr } from '../../i18n';
import Icon from '../Icon.vue';
import MoreMenu from '../MoreMenu.vue';
/** One picture on the whole screen. Swipe, the arrow keys or the buttons go to the next; the phone's back button closes it. */
const props = defineProps({ photos: Array, start: Number, manage: Boolean, cover: Number });
const emit = defineEmits(['close', 'changed']);
const at = ref(props.start); const el = ref(null); const loaded = ref(false); let left = false; let before = null;
const photo = computed(() => props.photos[at.value]);
const go = (by) => { const n = at.value + by; if (n >= 0 && n < props.photos.length) { at.value = n; loaded.value = false; } };
watch(at, () => { for (const k of [1, -1]) { const p = props.photos[at.value + k]; if (p) new Image().src = p.large; } }, { immediate: true });
watch(() => props.photos.length, (n) => { if (!n) close(); else if (at.value >= n) at.value = n - 1; });
const close = () => history.back(); const back = () => { if (!left) emit('close'); };
const keys = (e) => { if (document.querySelector('.modal')) return; if (e.key === 'Escape') close(); else if (e.key === 'ArrowRight') go(1); else if (e.key === 'ArrowLeft') go(-1); else if (e.key === 'Tab') { const all = [...el.value.querySelectorAll('button:not(:disabled)')]; const i = all.indexOf(document.activeElement); if (e.shiftKey ? i <= 0 : i === all.length - 1) { e.preventDefault(); all.at(e.shiftKey ? -1 : 0).focus(); } } };
// Swipe with one finger; two fingers are left to the browser.
let x0 = null; const down = (e) => { x0 = e.touches.length === 1 ? e.touches[0].clientX : null; }; const up = (e) => { if (x0 === null) return; const d = e.changedTouches[0].clientX - x0; x0 = null; if (Math.abs(d) > 50) go(d < 0 ? 1 : -1); };
const writing = ref(false); const form = useForm({ caption_sw: '', caption_en: '' });
const write = () => { form.reset({ caption_sw: photo.value.caption_sw ?? '', caption_en: photo.value.caption_en ?? '' }); writing.value = true; };
const save = async () => { if (await form.send('PUT', `gallery/photos/${photo.value.id}`)) { writing.value = false; emit('changed'); } };
const front = async () => { if (await act('PUT', `gallery/photos/${photo.value.id}`, { cover: true })) emit('changed'); };
const remove = async () => { if (await ask(t('Delete this picture? It cannot be put back.', 'Ufute picha hii? Haiwezi kurudishwa.')) && await act('DELETE', `gallery/photos/${photo.value.id}`)) emit('changed'); };
const mine = async () => { if (await ask(t('Ask KDTC to remove this picture, because you or your child is in it?', 'Uombe KDTC iondoe picha hii, kwa kuwa wewe au mtoto wako yumo?'))) act('POST', `gallery/photos/${photo.value.id}/ask`); };
onMounted(async () => { before = document.activeElement; history.pushState({ ...history.state, viewing: true }, ''); addEventListener('popstate', back); addEventListener('keydown', keys); document.documentElement.classList.add('viewing'); await nextTick(); el.value.querySelector('button').focus(); });
onBeforeUnmount(() => { left = true; removeEventListener('popstate', back); removeEventListener('keydown', keys); document.documentElement.classList.remove('viewing'); before?.focus?.(); });
</script>

<template>
    <Teleport to="body"><div v-if="photo" ref="el" class="viewer" role="dialog" aria-modal="true" :aria-label="t('Picture', 'Picha')" @contextmenu.prevent>
        <header><button type="button" :aria-label="t('Close', 'Funga')" @click="close"><Icon name="close" :size="26" /></button><span aria-live="polite">{{ at + 1 }} / {{ photos.length }}</span>
            <MoreMenu v-if="manage || me?.status === 'active'" :about="t('Picture', 'Picha')"><template v-if="manage"><button type="button" @click="write">{{ t('Write words under it', 'Andika maneno chini yake') }}</button><button v-if="photo.id !== cover" type="button" @click="front">{{ t('Use as the front picture', 'Iwe picha ya mbele') }}</button><button type="button" class="text-danger" @click="remove">{{ t('Delete the picture', 'Futa picha') }}</button></template><button v-else type="button" @click="mine">{{ t('I am in it; ask to remove it', 'Nimo; omba iondolewe') }}</button></MoreMenu><i v-else></i></header>
        <div class="stage" @touchstart.passive="down" @touchend.passive="up"><img :key="photo.id" :src="loaded ? photo.large : photo.small" :alt="tr(photo, 'caption') || t(`Picture ${at + 1}`, `Picha ya ${at + 1}`)" :style="{ aspectRatio: `${photo.width} / ${photo.height}`, '--r': photo.width / photo.height }" draggable="false"><img v-if="!loaded" class="ahead" :src="photo.large" alt="" @load="loaded = true">
            <button v-if="at > 0" type="button" class="go prev" :aria-label="t('Previous picture', 'Picha iliyotangulia')" @click="go(-1)">‹</button><button v-if="at < photos.length - 1" type="button" class="go next" :aria-label="t('Next picture', 'Picha inayofuata')" @click="go(1)">›</button></div>
        <p v-if="tr(photo, 'caption')" class="caption">{{ tr(photo, 'caption') }}</p></div></Teleport>
    <AppModal v-if="writing" :title="t('Words under the picture', 'Maneno chini ya picha')" @close="writing = false"><form class="d-grid gap-3" @submit.prevent="save"><FormField name="caption_sw" :form="form" :label="t('In Swahili', 'Kwa Kiswahili')" maxlength="300" /><FormField name="caption_en" :form="form" :label="t('In English (if you like)', 'Kwa Kiingereza (ukipenda)')" maxlength="300" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
</template>

<style>html.viewing { overflow: hidden; }</style>
<style scoped>
.viewer { position: fixed; inset: 0; z-index: 1040; display: flex; flex-direction: column; background: #0b1b20; color: #f4f1e6; user-select: none; -webkit-user-select: none; -webkit-touch-callout: none; }
header { flex: none; display: flex; justify-content: space-between; align-items: center; min-height: 56px; padding: max(.3rem, env(safe-area-inset-top)) .6rem .3rem; font-weight: 700; } header > button { width: 48px; height: 48px; display: grid; place-items: center; border: 0; background: none; color: inherit; } header > i { width: 48px; } header :deep(.dots) { color: inherit; }
.stage { position: relative; flex: 1; min-height: 0; display: grid; place-items: center; container-type: size; touch-action: pan-y pinch-zoom; } .stage img { width: min(100cqw, 100cqh * var(--r)); height: auto; object-fit: contain; } .stage .ahead { position: absolute; width: 1px; height: 1px; opacity: 0; }
.go { position: absolute; top: 50%; translate: 0 -50%; width: 52px; height: 72px; border: 0; border-radius: .6rem; background: #0b1b2099; color: #fff; font-size: 2.6rem; line-height: 1; } .prev { left: .5rem; } .next { right: .5rem; } @media (hover: none) { .go { display: none; } } .viewer button:focus-visible { outline: 3px solid var(--k-gold); outline-offset: -3px; }
.caption { flex: none; margin: 0 auto; max-width: 46em; padding: .8rem 1.2rem max(1rem, env(safe-area-inset-bottom)); text-align: center; font-size: 1.1rem; max-height: 28vh; overflow: auto; }
</style>

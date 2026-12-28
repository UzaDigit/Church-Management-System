<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import Icon from '../Icon.vue';
import { t } from '../../i18n';
/** Plays one voice note. Starting one stops the other. */
const props = defineProps({ src: String, seconds: Number });
const audio = ref(null); const on = ref(false); const at = ref(0); const bad = ref(false);
const long = computed(() => props.seconds || Math.round(Number.isFinite(audio.value?.duration) ? audio.value.duration : 0) || 1);
const time = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
const others = (e) => { if (e.detail !== audio.value) audio.value?.pause(); };
addEventListener('kdtc-play', others); onBeforeUnmount(() => { removeEventListener('kdtc-play', others); audio.value?.pause(); });
const flip = () => { if (on.value) return audio.value.pause(); dispatchEvent(new CustomEvent('kdtc-play', { detail: audio.value })); bad.value = false; audio.value.play().catch(() => { bad.value = true; }); };
const move = (e) => { audio.value.currentTime = Number(e.target.value); at.value = Number(e.target.value); };
</script>

<template>
    <div class="note"><audio ref="audio" :src="src" preload="none" @play="on = true" @pause="on = false" @ended="on = false; at = 0" @timeupdate="at = audio.currentTime"></audio>
        <button type="button" :aria-label="on ? t('Stop', 'Simamisha') : t('Listen to the voice note', 'Sikiliza ujumbe wa sauti')" @click="flip"><Icon :name="on ? 'pause' : 'play'" :size="22" /></button>
        <input type="range" min="0" :max="long" step="0.1" :value="at" :aria-label="t('Place in the voice note', 'Sehemu ya ujumbe wa sauti')" @input="move"><span class="num">{{ time(on || at ? at : long) }}</span>
        <small v-if="bad" class="w-100">{{ t('It cannot be played on this phone.', 'Haichezi kwenye simu hii.') }}</small></div>
</template>

<style scoped>.note { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; width: min(250px, 62vw); } button { width: 42px; height: 42px; flex: none; display: grid; place-items: center; border: 0; border-radius: 50%; background: var(--k-gold); color: var(--k-ink); } input { flex: 1; min-width: 0; accent-color: var(--k-gold); } span { font-size: .85rem; min-width: 2.4em; text-align: right; }</style>

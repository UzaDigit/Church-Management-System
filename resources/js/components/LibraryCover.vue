<script setup>
import { ref, watch } from 'vue';
import Icon from './Icon.vue';
import { KIND_ICON } from '../media';
/** The picture of a teaching. Without one, or when it cannot be fetched, a coloured cover with its sign. */
const props = defineProps({ src: String, kind: String, tone: { type: Number, default: 0 } });
const bad = ref(false); watch(() => props.src, () => { bad.value = false; });
</script>

<template><span class="cover" :class="`t${tone % 4}`"><Icon :name="KIND_ICON[kind] ?? 'series'" /><img v-if="src && !bad" :src="src" alt="" loading="lazy" @error="bad = true"><slot /></span></template>

<style scoped>
.cover { position: relative; display: block; aspect-ratio: 16 / 9; border-radius: .6rem; overflow: hidden; container-type: inline-size; color: var(--k-gold); background: linear-gradient(140deg, #24535c, #12303a); } .t1 { background: linear-gradient(140deg, #1F6B61, #123c3a); } .t2 { background: linear-gradient(140deg, #7d4a2b, #40251a); } .t3 { background: linear-gradient(140deg, #4a4470, #242242); }
img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; display: block; } .cover > .icon { position: absolute; inset: 0; display: grid; place-items: center; font-size: 26cqw !important; opacity: .9; }
</style>

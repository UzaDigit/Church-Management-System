<script setup>
import { computed, ref, watch } from 'vue';
const props = defineProps({ src: String, name: String, size: { type: Number, default: 40 }, tone: Number });
const failed = ref(false);
watch(() => props.src, () => { failed.value = false; });
const initials = computed(() => (props.name ?? '?').replace(/^(Eng|Dr|Rev|Mr|Mrs|Ms|Pr)\.?\s+/i, '').split(' ').slice(0, 2).map((w) => w[0]).join('').toUpperCase());
</script>

<template>
    <span class="avatar" :class="tone != null && 't' + tone" :style="{ width: size + 'px', height: size + 'px', fontSize: size * 0.38 + 'px' }"><img v-if="src && !failed" :src="src" :alt="name" loading="lazy" @error="failed = true"><template v-else>{{ initials }}</template></span>
</template>

<style scoped>.avatar { flex: none; display: inline-flex; align-items: center; justify-content: center; overflow: hidden; border-radius: 50%; background: var(--k-gold); color: var(--k-ink); font-weight: 800; } .t0 { background: #1f6b61; color: #fff; } .t1 { background: #96502f; color: #fff; } .t2 { background: #4d5fa8; color: #fff; } .t3 { background: #7b4a8e; color: #fff; } .t4 { background: #2d6f94; color: #fff; } .t5 { background: var(--k-gold); color: var(--k-ink); } img { width: 100%; height: 100%; object-fit: cover; }</style>

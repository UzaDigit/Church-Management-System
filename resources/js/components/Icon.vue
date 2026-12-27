<script setup>
import { computed } from 'vue';
import { ICONS } from '../icons';
const props = defineProps({ name: String, svg: String, size: { type: [Number, String], default: '1em' } });
const drawing = computed(() => props.svg ?? ICONS[props.name] ?? ICONS.book);
</script>

<!-- The drawings come from the bootstrap-icons package, not from people, so v-html is safe. -->
<template><span class="icon" aria-hidden="true" :style="{ fontSize: typeof size === 'number' ? size + 'px' : size }" v-html="drawing"></span></template>

<style scoped>.icon { display: inline-flex; flex: none; line-height: 1; } .icon :deep(svg) { width: 1em; height: 1em; }</style>

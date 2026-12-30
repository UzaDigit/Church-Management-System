<script setup>
/** The parts of a long page, one at a time. On a phone the row slides sideways instead of filling the screen. parts: [key, name, number] */
defineProps({ parts: Array, label: String }); const now = defineModel();
const choose = (k, e) => { now.value = k; e.currentTarget.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' }); };
</script>

<template><div class="parts" role="group" :aria-label="label"><button v-for="[k, name, n] in parts" :key="k" type="button" :aria-pressed="now === k" @click="choose(k, $event)">{{ name }}<i v-if="n">{{ n }}</i></button></div></template>

<style scoped>
.parts { display: flex; gap: .3rem; padding: .3rem; border-radius: .8rem; background: var(--c-soft); overflow-x: auto; scrollbar-width: none; overscroll-behavior-x: contain; max-width: 100%; justify-self: start; } .parts::-webkit-scrollbar { display: none; } button { flex: none; display: inline-flex; align-items: center; gap: .45rem; min-height: 44px; padding: 0 1rem; border: 0; border-radius: .6rem; background: none; color: inherit; font: inherit; font-weight: 700; white-space: nowrap; } [aria-pressed='true'] { background: var(--c-card); color: var(--t-act); box-shadow: 0 1px 4px #0003; } i { font-style: normal; font-size: .8rem; font-weight: 800; border-radius: 10px; padding: 0 7px; line-height: 20px; background: var(--k-gold); color: var(--k-ink); }
@media (min-width: 992px) and (hover: hover) and (pointer: fine) { button { min-height: 36px; padding: 0 .85rem; } }
</style>

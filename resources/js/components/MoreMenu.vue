<script setup>
import { onBeforeUnmount, ref } from 'vue';
import Icon from './Icon.vue';
import { t } from '../i18n';
/** Three dots that open a short list of actions, so buttons do not crowd the page. */
defineProps({ about: String });
const open = ref(false); const box = ref(null);
const out = (e) => { if (e.key === 'Escape') { shut(); box.value?.querySelector('button')?.focus(); } else if (e.type === 'click' && !box.value?.contains(e.target)) shut(); };
const shut = () => { open.value = false; document.removeEventListener('click', out); document.removeEventListener('keydown', out); };
const flip = () => { if (open.value) return shut(); open.value = true; document.addEventListener('click', out); document.addEventListener('keydown', out); };
onBeforeUnmount(shut);
</script>

<template><div ref="box" class="more"><button type="button" class="dots" :aria-expanded="open" :aria-label="t('More: ', 'Zaidi: ') + about" @click="flip"><Icon name="more" :size="20" /></button><div v-if="open" class="list" @click="!$event.target.closest('label') && shut()" @change="shut"><slot /></div></div></template>

<style scoped>
.more { position: relative; flex: none; } .dots { width: 44px; height: 44px; border: 0; border-radius: 50%; background: transparent; color: inherit; display: grid; place-items: center; } .dots:hover, .dots[aria-expanded='true'] { background: #8fb5af40; }
.list { position: absolute; z-index: 20; right: 0; top: 100%; min-width: 210px; padding: .35rem; border-radius: .6rem; background: var(--c-card); color: var(--t-deep); border: 1px solid var(--c-line); box-shadow: 0 10px 30px #0004; }
.list :deep(:is(button, a, label)) { display: block; width: 100%; padding: .65rem .8rem; border: 0; border-radius: .4rem; background: none; color: inherit; text-align: left; text-decoration: none; font-weight: 600; cursor: pointer; } .list :deep(:is(button, a, label):hover) { background: var(--c-soft); } .list :deep(.bad) { color: var(--t-bad); }
</style>

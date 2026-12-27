<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { t } from '../i18n';
/** Shows the first lines of a long text; the button appears only when something is hidden. */
const props = defineProps({ text: String, lines: { type: Number, default: 3 }, about: String });
const open = ref(false); const more = ref(false); const box = ref(null); let watcher;
const look = () => { if (!open.value && box.value) more.value = box.value.scrollHeight > box.value.clientHeight + 4; };
onMounted(() => { look(); watcher = new ResizeObserver(look); watcher.observe(box.value); document.fonts?.ready.then(look); });
onBeforeUnmount(() => watcher?.disconnect());
watch(() => props.text, () => { open.value = false; nextTick(look); });
</script>

<template><div class="short"><p ref="box" class="words" :class="{ cut: !open }" :style="{ '--lines': lines }">{{ text }}</p><button v-if="more" type="button" :aria-expanded="open" :aria-label="(open ? t('Show less', 'Punguza') : t('Read more', 'Soma zaidi')) + (about ? `: ${about}` : '')" @click="open = !open">{{ open ? t('Show less', 'Punguza') : t('Read more', 'Soma zaidi') }}</button></div></template>

<style scoped>
p { margin: 0; line-height: 1.45; } .cut { display: -webkit-box; -webkit-line-clamp: var(--lines); -webkit-box-orient: vertical; overflow: hidden; }
button { border: 0; background: none; padding: 0; min-height: 44px; color: var(--t-act); font-weight: 800; text-decoration: underline; text-underline-offset: 3px; }
</style>

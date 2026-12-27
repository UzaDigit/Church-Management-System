<script setup>
import { computed } from 'vue';
/** Plain text with "## " for a heading and "- " for a list item. Nothing in it can run as a page. */
const props = defineProps({ text: String });
const parts = computed(() => { const out = []; for (const raw of (props.text ?? '').split(/\r?\n/)) { const line = raw.trim(); if (!line) continue; if (line.startsWith('## ')) out.push({ h: line.slice(3) }); else if (line.startsWith('- ')) { const last = out.at(-1); last?.list ? last.list.push(line.slice(2)) : out.push({ list: [line.slice(2)] }); } else out.push({ p: line }); } return out; });
</script>

<template><div><template v-for="(x, i) in parts" :key="i"><h2 v-if="x.h" class="h4 mt-4 mb-2">{{ x.h }}</h2><ul v-else-if="x.list" class="mb-3"><li v-for="(l, n) in x.list" :key="n" class="mb-1">{{ l }}</li></ul><p v-else>{{ x.p }}</p></template></div></template>

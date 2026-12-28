<script setup>
import { openSource } from '../source';
/** A figure in a table or a sentence, which opens its records when there are any and the person may see them. */
defineProps({ value: [String, Number], src: Object, title: String });
</script>

<template><button v-if="src" type="button" class="see num" @click="openSource(src, title)">{{ value }}</button><span v-else class="num">{{ value }}</span></template>

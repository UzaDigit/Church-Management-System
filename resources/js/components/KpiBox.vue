<script setup>
import { RouterLink } from 'vue-router';
import { openSource } from '../source';
/** One figure inside .kpis. With src it can be pressed, with to it leads to a page. */
defineProps({ value: [String, Number], label: String, src: Object, to: Object });
</script>

<template><component :is="to ? RouterLink : src ? 'button' : 'div'" :to="to" :type="src ? 'button' : null" class="kpi" :class="{ go: src || to }" @click="openSource(src, label)"><b class="num">{{ value }}</b><span>{{ label }}<slot /></span></component></template>

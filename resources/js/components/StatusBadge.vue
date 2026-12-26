<script setup>
import { STATUS } from '../labels';
defineProps({ status: String });
</script>

<template><span class="badge" :class="STATUS[status][0]">{{ STATUS[status][1]() }}</span></template>

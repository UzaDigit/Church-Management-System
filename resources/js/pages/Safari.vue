<script setup>
import AuthLayout from '../layouts/AuthLayout.vue';
import SafariCourse from '../components/SafariCourse.vue';
</script>
<!-- For visitors, and for someone who waits for approval. Members have the same course inside the app. -->
<template><AuthLayout :width="700"><SafariCourse /></AuthLayout></template>

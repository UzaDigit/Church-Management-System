<script setup>
/** Plays audio inside KDTC, without the browser's download button or its "save audio" menu. */
defineProps({ src: String, auto: Boolean });
</script>

<template><audio :src="src" controls controlslist="nodownload" :autoplay="auto" :preload="auto ? 'auto' : 'none'" @contextmenu.prevent></audio></template>

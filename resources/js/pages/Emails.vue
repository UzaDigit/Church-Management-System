<script setup>
import MailSettings from '../components/MailSettings.vue';
import NoticeChannel from '../components/NoticeChannel.vue';
</script>

<template><NoticeChannel kind="emails" v-slot="{ sender, close, saved }"><MailSettings :mail="sender" @close="close" @saved="saved" /></NoticeChannel></template>

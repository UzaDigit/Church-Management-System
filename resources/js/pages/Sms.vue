<script setup>
import NoticeChannel from '../components/NoticeChannel.vue';
import SmsSettings from '../components/SmsSettings.vue';
</script>

<template><NoticeChannel kind="sms" v-slot="{ sender, close, saved }"><SmsSettings :sms="sender" @close="close" @saved="saved" /></NoticeChannel></template>

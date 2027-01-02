<script setup>
import { t } from '../i18n';
import EventPlanner from '../components/EventPlanner.vue';
/** The calendar for everyone, and for those who lead the same calendar as a tool of work (route plan-events). */
defineProps({ manage: Boolean });
</script>

<template>
    <EventPlanner :manage="manage" :key="String(manage)"><h1>{{ manage ? t('Plan events', 'Panga matukio') : t('Events calendar', 'Kalenda ya matukio') }}</h1></EventPlanner>
</template>

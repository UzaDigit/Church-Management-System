<script setup>
import { t } from '../i18n';
import EventPlanner from './EventPlanner.vue';
/** Events and programmes of the public page: the calendar itself, with everything that can be done there. */
</script>

<template>
    <EventPlanner id="programmes" manage><div><h2 class="h4 mb-1">{{ t('Programmes and events', 'Programu na matukio') }}</h2><p class="small text-secondary mb-0">{{ t('This is the same calendar as Plan events. What is marked “Show on the public page” appears there by itself: this week’s under This week, the rest under Special programmes.', 'Hii ni kalenda ileile ya Panga matukio. Kilichowekwa alama “Onyesha kwenye ukurasa wa umma” kinaonekana huko chenyewe: cha wiki hii kwenye Wiki hii, kingine kwenye Programu maalum.') }}</p></div></EventPlanner>
</template>

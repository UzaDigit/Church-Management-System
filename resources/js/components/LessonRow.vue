<script setup>
import { clock, date, named, span, t, tr, weekday } from '../i18n';
/** One lesson of a class on the calendar. Its day is set in the class, so here it is only read. */
defineProps({ lesson: Object });
</script>

<template>
    <div class="list-row"><div><b>{{ named(lesson) }}</b> <span class="badge b-plain">{{ t('Class', 'Darasa') }}</span><div class="small text-secondary">{{ weekday(lesson.starts_on) }} {{ date(lesson.starts_on) }}<template v-if="lesson.start_time">, {{ lesson.minutes ? span(lesson.start_time, lesson.minutes) : clock(lesson.start_time) }}</template></div><div class="small">{{ tr(lesson, 'details') }}</div></div>
        <RouterLink class="btn btn-sm" :class="lesson.mine ? 'btn-primary' : 'btn-outline-primary'" :to="{ name: 'classes', query: { class: lesson.class } }">{{ lesson.mine || !lesson.enrolling ? t('Open the class', 'Fungua darasa') : t('See and join', 'Tazama na ujiunge') }}</RouterLink></div>
</template>

<script setup>
import { computed, ref } from 'vue';
import AbsenceBox from './AbsenceBox.vue';
import MeetingLink from './MeetingLink.vue';
import { act, can, load, store } from '../store';
import { clock, date, t, today, tr, weekday } from '../i18n';
/** The one event that comes next, large, with the answer the member gives to it. */
const a = computed(() => store.state.activities.find((x) => x.upcoming && !x.month_only) ?? store.state.activities.find((x) => x.upcoming));
defineProps({ lead: Boolean }); const away = ref(false);
const tomorrow = (() => { const d = new Date(`${today()}T12:00:00Z`); d.setUTCDate(d.getUTCDate() + 1); return d.toISOString().slice(0, 10); })();
const day = computed(() => (a.value.month_only ? date(a.value.starts_on, true) : a.value.starts_on <= today() ? t('Today', 'Leo') : a.value.starts_on === tomorrow ? t('Tomorrow', 'Kesho') : weekday(a.value.starts_on)));
</script>

<template>
    <section class="next" :aria-label="t('Next event', 'Tukio linalofuata')"><template v-if="a">
        <p class="when"><b>{{ day }}</b><span v-if="!a.month_only">{{ date(a.starts_on) }}<template v-if="a.start_time">, {{ clock(a.start_time) }}</template></span></p>
        <h2>{{ tr(a, 'title') }}</h2>
        <template v-if="lead"><dl><div><dt>{{ t('will attend', 'watahudhuria') }}</dt><dd>{{ a.going_count }}</dd></div><div v-if="a.away_count !== undefined"><dt>{{ t('will not', 'hawatahudhuria') }}</dt><dd>{{ a.away_count }}</dd></div></dl>
            <div class="answer"><RouterLink v-if="can.attendance && !a.month_only" class="yes" :to="{ name: 'attendance', query: { date: a.starts_on } }">{{ t('Attendance list', 'Orodha ya mahudhurio') }}</RouterLink><RouterLink :to="{ name: 'roster' }">{{ t('Serving roster', 'Zamu za kuhudumu') }}</RouterLink></div></template>
        <template v-else><p v-if="a.away" class="said">{{ t('You told the leaders that you will not attend.', 'Umewaambia viongozi kuwa hutahudhuria.') }}</p>
        <MeetingLink v-if="a.meeting && !a.away" :meeting="a.meeting" big class="mb-3" @due="load" />
        <div class="answer"><button type="button" class="yes" :class="{ on: a.going }" :aria-pressed="a.going" :disabled="store.busy" @click="act('POST', `activities/${a.id}/going`, { going: !a.going })">{{ a.going ? '✓ ' : '' }}{{ t('I will attend', 'Nitahudhuria') }}</button><button v-if="!a.going" type="button" :class="{ on: a.away }" :aria-pressed="a.away" @click="away = true">{{ a.away ? '✓ ' : '' }}{{ t('I will not attend', 'Sitahudhuria') }}</button></div>
        </template><AbsenceBox v-if="away" :activity="a" @close="away = false" /></template><h2 v-else class="mb-0">{{ t('Nothing is planned yet.', 'Bado hakuna kilichopangwa.') }}</h2>
        <RouterLink :to="{ name: 'activities' }">{{ t('See all events', 'Ona matukio yote') }} ›</RouterLink></section>
</template>

<style scoped>
/* Buttons of the meeting stand on the dark card, so they are light here in both themes. */
:deep(.btn-outline-primary) { --bs-btn-color: var(--k-cream); --bs-btn-border-color: var(--k-cream); --bs-btn-hover-color: var(--k-ink); --bs-btn-hover-bg: var(--k-cream); --bs-btn-hover-border-color: var(--k-cream); --bs-btn-active-color: var(--k-ink); --bs-btn-active-bg: var(--k-cream); } :deep(.text-secondary) { color: var(--k-soft) !important; }
.next { padding: 1rem 1.1rem .9rem; border-radius: 1rem; background: var(--k-teal); color: var(--k-cream); } .when { display: flex; flex-wrap: wrap; align-items: baseline; gap: .1rem .6rem; margin: 0; } .when b { color: var(--k-gold); font-size: 1.15rem; font-weight: 900; } h2 { font-size: 1.3rem; line-height: 1.15; margin: .1rem 0 .7rem; } .next :deep(.text-secondary) { color: var(--k-soft) !important; } .said { margin: -.4rem 0 .9rem; }
.answer { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: .6rem; } .answer > * { min-height: 44px; padding: .4rem .7rem; border: 2px solid #6d8f95; border-radius: .7rem; background: none; color: inherit; font: inherit; font-weight: 800; line-height: 1.15; display: grid; place-items: center; text-align: center; text-decoration: none; } dl { display: flex; gap: 1.8rem; margin: 0 0 1rem; } dl div { display: flex; flex-direction: column-reverse; } dt { font-weight: 500; color: var(--k-soft); line-height: 1.1; } dd { margin: 0; font-size: var(--figure); font-weight: 900; line-height: 1.1; } .answer .yes { background: var(--k-cream); border-color: var(--k-cream); color: var(--k-ink); } .answer .on, .answer .yes.on { background: var(--k-gold); border-color: var(--k-gold); color: var(--k-ink); }
.next > a { display: inline-flex; align-items: center; min-height: 44px; margin-top: .4rem; color: var(--k-cream); font-weight: 700; }
</style>

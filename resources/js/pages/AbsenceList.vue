<script setup>
import Reach from '../components/Reach.vue';
import { computed, ref, watch } from 'vue';
import { can, usePage } from '../store';
import { word } from '../labels';
import { asQuery, useDates } from '../dates';
import { date, t, tr, weekday } from '../i18n';
/** For the leaders: who said they will not come, event by event. */
const past = ref(false); const dates = useDates('week', -1); const page = usePage(() => `absences/all?${past.value ? asQuery(dates.value) : ''}`, { today: '', list: [] }); watch([past, dates], page.reload);
const rows = computed(() => { const list = page.data.list.filter((x) => (x.last < page.data.today) === past.value); return past.value ? [...list].reverse() : list; });
</script>

<template>
    <div class="d-grid gap-4"><div><h1 class="mb-1">{{ t('Who will not attend', 'Watakaokosa kuhudhuria') }}</h1><p class="mb-0">{{ t('Members told you this beforehand. It also shows on the attendance list.', 'Wanachama wametoa taarifa hizi mapema. Zinaonekana pia kwenye orodha ya mahudhurio.') }}</p></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-sm" :class="past ? 'btn-outline-primary' : 'btn-dark'" :aria-pressed="!past" @click="past = false">{{ t('Coming', 'Yanayokuja') }}</button><button type="button" class="btn btn-sm" :class="past ? 'btn-dark' : 'btn-outline-primary'" :aria-pressed="past" @click="past = true">{{ t('Past', 'Yaliyopita') }}</button><RouterLink v-if="can.attendance" class="btn btn-sm btn-outline-primary ms-auto" :to="{ name: 'attendance' }">{{ t('Attendance', 'Mahudhurio') }}</RouterLink></div>
        <DateRange v-if="past" v-model="dates" bare past />
        <p v-if="page.ready && !rows.length" class="mb-0">{{ past ? t('Nobody.', 'Hakuna.') : t('Nobody has said they will miss anything.', 'Hakuna aliyesema atakosa kuhudhuria.') }}</p>
        <section v-for="x in rows" :key="x.key" class="card"><div class="card-body"><h2 class="card-title mb-0">{{ tr(x, 'title') }}</h2><p class="small mb-2">{{ x.month_only ? date(x.on, true) : `${weekday(x.on)}, ${date(x.on)}` }} · {{ t(`${x.people.length} will not come`, `Hawatakuja: ${x.people.length}`) }}</p>
            <div v-for="p in x.people" :key="p.id" class="list-row"><div><b>{{ p.name }}</b> <span v-if="p.new" class="badge b-wait">{{ t('New', 'Mpya') }}</span><div>{{ word('absence', p.reason) }}<template v-if="p.note">: {{ p.note }}</template></div><div class="small text-secondary">{{ t('Told on', 'Alisema') }} {{ date(p.said_on) }}</div></div><Reach :phone="p.phone" :name="p.name" /></div></div></section>
    </div>
</template>

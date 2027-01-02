<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { date, dayName, t, today, tr, weekday } from '../i18n';
import ActivityRow from './ActivityRow.vue';
import LessonRow from './LessonRow.vue';
/** One month at a time. Tapping a day shows its events below. */
const props = defineProps({ rows: Array, canAdd: Boolean, manage: Boolean, event: Number });
const emit = defineEmits(['add', 'edit', 'repeat']);
const iso = (y, m, d) => `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
// Opened for one event (/app/activities?event=5): its month and day, and the event itself marked.
const asked = props.rows.find((a) => a.kind !== 'class' && a.id === props.event);
const month = ref((asked?.starts_on ?? today()).slice(0, 7)); const picked = ref(!asked ? today() : asked.month_only ? null : asked.starts_on);
onMounted(async () => { if (!asked) return; await nextTick(); const el = document.getElementById(`event-${asked.id}`); if (!el) return; setTimeout(() => { el.scrollIntoView({ block: 'center' }); el.classList.add('asked'); }, 150); });
const parts = computed(() => month.value.split('-').map(Number));
const shift = (n) => { const d = new Date(parts.value[0], parts.value[1] - 1 + n, 1); return iso(d.getFullYear(), d.getMonth() + 1, 1).slice(0, 7); };
const first = (() => { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() - 2); return iso(d.getFullYear(), d.getMonth() + 1, 1).slice(0, 7); })();
const last = computed(() => { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() + 12); return [iso(d.getFullYear(), d.getMonth() + 1, 1).slice(0, 7), ...props.rows.map((a) => (a.ends_on ?? a.starts_on).slice(0, 7))].sort().at(-1); });
const on = (day) => props.rows.filter((a) => !a.month_only && a.starts_on <= day && (a.ends_on ?? a.starts_on) >= day);
const cells = computed(() => {
    const [y, m] = parts.value;
    const days = new Date(y, m, 0).getDate();
    return [...Array(new Date(y, m - 1, 1).getDay()).fill(null), ...Array.from({ length: days }, (_, i) => ({ n: i + 1, day: iso(y, m, i + 1), events: on(iso(y, m, i + 1)) }))];
});
const undated = computed(() => props.rows.filter((a) => a.month_only && a.starts_on.startsWith(month.value)));
const chosen = computed(() => (picked.value ? on(picked.value) : []));
// Another month opens on today, or on its first day with an event.
watch(month, (m) => { if (!picked.value?.startsWith(m)) picked.value = today().startsWith(m) ? today() : cells.value.find((c) => c?.events.length)?.day ?? null; });
const label = (c) => [`${dayName(new Date(...c.day.split('-').map((x, i) => x - (i === 1))).getDay())} ${date(c.day)}`, ...c.events.map((a) => tr(a, 'title'))].join(', ');
</script>

<template>
    <div class="d-grid gap-3">
        <div class="card"><div class="card-body p-2 p-md-3">
            <div class="d-flex align-items-center gap-2 mb-2"><button class="btn btn-outline-primary turn" :disabled="month <= first" :aria-label="t('Previous month', 'Mwezi uliopita')" @click="month = shift(-1)">‹</button><h2 class="h4 mb-0 flex-grow-1 text-center" aria-live="polite">{{ date(month + '-01', true) }}</h2><button class="btn btn-outline-primary turn" :disabled="month >= last" :aria-label="t('Next month', 'Mwezi ujao')" @click="month = shift(1)">›</button></div>
            <div class="month">
                <div v-for="d in 7" :key="'h' + d" class="head" aria-hidden="true"><span class="d-md-none">{{ t(dayName(d - 1).slice(0, 2), ['Jpl', 'Jtt', 'Jnn', 'Jtn', 'Alh', 'Iju', 'Jms'][d - 1]) }}</span><span class="d-none d-md-inline">{{ dayName(d - 1) }}</span></div>
                <template v-for="(c, i) in cells" :key="month + i"><span v-if="!c"></span>
                    <button v-else type="button" class="day" :class="{ on: c.day === picked, now: c.day === today(), has: c.events.length }" :aria-label="label(c)" :aria-pressed="c.day === picked" @click="picked = c.day"><b>{{ c.n }}</b>
                        <span class="dots d-md-none"><i v-for="a in c.events.slice(0, 4)" :key="a.key" :class="a.kind"></i></span>
                        <span class="d-none d-md-grid names"><span v-for="a in c.events.slice(0, 3)" :key="a.key" :class="a.kind">{{ tr(a, 'title') }}</span><small v-if="c.events.length > 3">+{{ c.events.length - 3 }}</small></span></button></template>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3 small mt-2 px-1"><button v-if="month !== today().slice(0, 7)" class="btn btn-sm btn-link p-0 ms-auto" @click="month = today().slice(0, 7); picked = today()">{{ t('Back to today', 'Rudi leo') }}</button></div>
        </div></div>
        <div v-if="undated.length" class="card"><div class="card-body"><h2 class="card-title">{{ t('This month, date not fixed yet', 'Mwezi huu, tarehe bado haijapangwa') }}</h2><ActivityRow v-for="a in undated" :key="a.id" :activity="a" :manage="manage" @edit="emit('edit', a)" /></div></div>
        <div v-if="picked" class="card"><div class="card-body"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><h2 class="card-title mb-0">{{ weekday(picked) }}, {{ date(picked) }}</h2><button v-if="canAdd" class="btn btn-sm btn-outline-primary" @click="emit('add', picked)">{{ t('Add on this day', 'Ongeza siku hii') }}</button></div>
            <template v-for="a in chosen" :key="a.key"><LessonRow v-if="a.kind === 'class'" :lesson="a" :can-repeat="canAdd" @repeat="emit('repeat', a)" /><ActivityRow v-else :activity="a" :manage="manage" @edit="emit('edit', a)" @repeat="emit('repeat', { ...a, kind: 'event' })" /></template><p v-if="!chosen.length" class="text-secondary mb-0">{{ t('No events on this day.', 'Hakuna tukio siku hii.') }}</p></div></div>
    </div>
</template>

<style scoped>
:deep(.asked) { background: var(--c-note); outline: 2px solid var(--k-gold); outline-offset: 6px; border-radius: .4rem; }
.turn { width: 48px; font-size: 1.6rem; line-height: 1; padding: 0; }
.month { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 3px; } .head { text-align: center; font-size: .9rem; font-weight: 700; color: var(--bs-secondary-color); padding: .25rem 0; overflow: hidden; }
.day { display: flex; flex-direction: column; align-items: center; gap: 4px; min-height: 52px; padding: 6px 2px; border: 1px solid transparent; border-radius: .5rem; background: transparent; color: inherit; } .day b { font-weight: 500; line-height: 1.5; min-width: 1.6em; border-radius: 1em; }
.day.has { background: var(--c-soft); } .day.has b { font-weight: 800; } .day.now b { background: var(--k-gold); color: var(--k-ink); font-weight: 800; } .day.on { border: 2px solid var(--t-act); }
.dots { display: flex; gap: 3px; } i { width: 7px; height: 7px; border-radius: 50%; background: var(--k-act); } i.class { background: #6a4fa3; border-radius: 2px; } i.special { background: #c98000; border-radius: 1px; transform: rotate(45deg); }
.names { width: 100%; gap: 3px; } .names > span { font-size: .82rem; font-weight: 700; line-height: 1.2; text-align: left; padding: 2px 5px; border-radius: 4px; background: var(--k-act); color: #fff; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .names > span.class { background: #6a4fa3; } .names > span.special { background: var(--k-gold); color: var(--k-ink); }
@media (min-width: 768px) { .day { min-height: 104px; align-items: stretch; text-align: left; padding: 6px; border-color: var(--bs-border-color); } .day b { align-self: flex-start; text-align: center; } }
</style>

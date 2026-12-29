<script setup>
import { computed } from 'vue';
import { clockNow, phase, store } from '../store';
import { date, lasts, named, span, t, today, tr, undated, weekday } from '../i18n';
import LibraryCover from './LibraryCover.vue';
/** One class as a cover, like a series in the library: its picture, how many lessons it has, and what comes next. Pressing it opens the lessons. */
const props = defineProps({ c: Object, tone: Number, big: Boolean, open: Boolean, controls: String });
const emit = defineEmits(['open']);
const c = computed(() => props.c);
const centre = computed(() => store.state.public.centres.find((x) => x.id === c.value.centre_id)?.name);
const next = computed(() => clockNow.value && c.value.weeks.find((w) => !w.ended && phase(w) !== 'held'));
const live = computed(() => c.value.is_open !== false && next.value && phase(next.value) === 'live');
const n = computed(() => c.value.weeks.length);
const lessons = computed(() => t(n.value === 1 ? '1 lesson' : `${n.value} lessons`, `Masomo ${n.value}`));
const part = (w) => (c.value.kind === 'journey' ? t(`Week ${w.week}`, `Wiki ya ${w.week}`) : t(`Lesson ${w.week}`, `Somo la ${w.week}`));
const title = (w) => (/\d$/.test(tr(w, 'title') ?? '') ? '' : `: ${tr(w, 'title')}`);
const line = computed(() => (c.value.is_open === false ? t('Finished', 'Limemalizika') : next.value && undated(next.value) ? c.value.enrolling ? t('Join now. You will be told when the date is set.', 'Jiunge sasa. Utajulishwa tarehe ikipangwa.') : t('The dates will be announced.', 'Tarehe zitatangazwa.') : !next.value ? t('All the lessons were held', 'Masomo yote yamefanyika') : `${live.value ? t('On now: ', 'Linaendelea sasa: ') : t('Next: ', 'Linalofuata: ')}${part(next.value)}${title(next.value)}${live.value ? '' : `, ${date(next.value.held_on)}${next.value.start_time ? `, ${span(next.value.start_time, c.value.length)}` : ''}`}`));
</script>

<template>
    <article class="course" :class="{ big, open }"><button type="button" class="face" :aria-expanded="open" :aria-controls="controls" :aria-label="`${named(c)}, ${lessons}`" @click="emit('open')"><LibraryCover :src="t(c.picture_en ?? c.picture, c.picture)" :tone="tone"><span class="n">{{ lessons }}</span><span v-if="live" class="live">● {{ t('On now', 'Sasa') }}</span></LibraryCover></button>
        <div class="words"><h3>{{ named(c) }}</h3><p class="by">{{ [c.teacher && t('Teacher: ', 'Mwalimu: ') + c.teacher, centre, undated(c) ? t('dates to be announced', 'tarehe zitatangazwa') : (c.starts_on > today() ? t('starts ', 'linaanza ') : t('started ', 'lilianza ')) + date(c.starts_on), !undated(c) && c.every === 7 && t(`every ${weekday(c.starts_on)}`, `kila ${weekday(c.starts_on)}`), c.length && lasts(c.length), c.count && c.count + ' ' + t('students', 'wanafunzi')].filter(Boolean).join(' · ') }}</p><p class="next">{{ line }}</p><p v-if="named(c, 'about')" class="about">{{ named(c, 'about') }}</p><slot name="more" />
            <div class="do"><button type="button" class="btn" :class="open ? 'btn-dark' : 'btn-primary'" @click="emit('open')">{{ open ? t('Close the lessons', 'Funga masomo') : t('See the lessons', 'Tazama masomo') }}</button><slot /></div></div></article>
</template>

<style scoped>
.course { display: flex; flex-direction: column; min-width: 0; background: var(--c-card); border-radius: 1rem; overflow: hidden; border: 1px solid var(--c-line); } .course.open { border-color: var(--k-gold); box-shadow: 0 0 0 3px var(--k-gold); }
.face { display: block; width: 100%; padding: 0; border: 0; background: none; } .face:focus-visible { outline: 3px solid var(--k-gold); outline-offset: -3px; } .face :deep(.cover) { border-radius: 0; } .n { position: absolute; left: .7rem; bottom: .7rem; background: var(--k-gold); color: var(--k-ink); font-weight: 900; font-size: 1.05rem; border-radius: .45rem; padding: .2rem .7rem; } .live { position: absolute; right: .7rem; top: .7rem; background: #a52222; color: #fff; font-weight: 800; border-radius: .4rem; padding: .1rem .6rem; }
.words { flex: 1; display: flex; flex-direction: column; padding: 1rem 1.1rem 1.1rem; min-width: 0; } h3 { font-size: 1.4rem; line-height: 1.15; margin: 0 0 .3rem; overflow-wrap: anywhere; } .by { margin: 0 0 .4rem; color: var(--t-dim); font-size: 1rem; line-height: 1.35; } .next { margin: 0 0 .9rem; font-weight: 700; color: var(--t-act); line-height: 1.3; } .about { margin: 0 0 1rem; display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; white-space: pre-line; } .do { margin-top: auto; display: flex; flex-wrap: wrap; gap: .6rem; }
@media (min-width: 860px) { .big { display: grid; grid-template-columns: minmax(0, 6fr) minmax(0, 6fr); } .big .words { justify-content: center; padding: 1.6rem 2rem; } .big h3 { font-size: 2.1rem; } .big .do { margin-top: 0; } }
</style>

<script setup>
import { computed, ref } from 'vue';
import { store, useForm, usePage } from '../store';
import { clock, date, t, today, tr, undated } from '../i18n';
import { shrink, thumbSize } from '../pictures';
/** Starts a class or changes it. A new one begins from the journey, an area of training or a special programme, whose words fill the form. */
const props = defineProps({ item: Object, people: Array });
const emit = defineEmits(['close', 'saved', 'finish']);
const c = props.item; const from = usePage(c ? null : 'classes/sources', { ready: [], training: [], programmes: [] });
const KEYS = ['name', 'name_en', 'about_en', 'starts_on', 'start_time', 'meeting_url', 'teacher_id', 'centre_id', 'about', 'lessons', 'every', 'enrolling'];
const JOURNEY = () => ({ name: 'Safari ya Kugundua Kusudi', name_en: 'Purpose Discovery Journey', about_en: '', kind: 'journey', ready: null, undated: false, activity_id: null, starts_on: today(), start_time: '', meeting_url: '', teacher_id: null, centre_id: null, about: '', lessons: 10, every: 7, topics: '', enrolling: true, is_open: true, image: null, no_image: false });
const form = useForm({}); form.reset(c ? { ...Object.fromEntries(KEYS.map((k) => [k, c[k] ?? (['teacher_id', 'centre_id'].includes(k) ? null : '')])), is_open: c.is_open, kind: c.kind, undated: undated(c), starts_on: undated(c) ? '' : c.starts_on, image: null, no_image: false } : JOURNEY());
const cover = computed(() => form.data.image ?? (c && !form.data.no_image ? c.picture : null)); const own_cover = computed(() => form.data.image || (c?.own_cover && !form.data.no_image));
const choose = async (e) => { const f = e.target.files[0]; e.target.value = ''; const x = f && await shrink(f); if (x) { form.data.image = x; form.data.no_image = false; } };
const source = ref('journey'); const follow = ref(false);
const chosen = computed(() => { const [k, i] = source.value.split(':'); return from.data[k]?.[i] ?? null; });
const programme = computed(() => source.value.startsWith('programmes'));
const own = computed(() => form.data.kind !== 'journey');
/** Lessons of a programme that lasts some days: one on each day. Otherwise the coordinator writes the number. */
const days = (x) => (x.month_only ? '' : x.ends_on && x.ends_on > x.starts_on ? Math.round((new Date(x.ends_on) - new Date(x.starts_on)) / 864e5) + 1 : 1);
const pull = () => {
    const x = chosen.value; const d = form.data; const keep = { image: d.image, teacher_id: d.teacher_id, centre_id: d.centre_id, enrolling: d.enrolling };
    form.reset({ ...JOURNEY(), ...keep }); follow.value = !!x?.journey;
    if (!x) return;
    Object.assign(form.data, { name: x.name_sw, name_en: x.name_en, about: x.about_sw, about_en: x.about_en });
    if (programme.value) { const n = days(x); Object.assign(form.data, { activity_id: x.id, starts_on: x.starts_on > today() ? x.starts_on : today(), start_time: x.start_time?.slice(0, 5) ?? '', meeting_url: x.meeting_url ?? '' }); shape(n, n > 1 ? 1 : 7); } else shape(x.lessons ?? '', 7);
    form.data.ready = x.ready ?? null;
};
const shape = (lessons = '', every = 7) => { const j = follow.value; Object.assign(form.data, { kind: j ? 'journey' : programme.value ? 'programme' : 'training', lessons: j ? 10 : lessons, every: j ? 7 : every }); };
const save = async () => {
    const d = form.data; if (d.undated) d.starts_on = null; const words = d.topics ?? '';
    for (const k of ['meeting_url', 'start_time', 'about', 'name_en', 'about_en']) d[k] ||= null;
    const topics = words.split('\n').map((x) => x.trim()).filter(Boolean).slice(0, 60);
    if (!c) { d.topics = topics; if (own.value && !d.lessons && topics.length) d.lessons = topics.length; }
    const ok = await (c ? form.send('PUT', `classes/${c.id}`) : form.send('POST', 'classes'));
    if (ok) emit('saved'); else if (!c) d.topics = words;
};
const first = computed(() => Object.values(form.errors)[0]);
</script>

<template>
    <AppModal wide :title="c ? t('Edit class', 'Hariri darasa') : t('New class', 'Anzisha darasa')" @close="emit('close')"><form class="row g-3" @submit.prevent="save">
        <div v-if="!c" class="col-12"><label class="form-label" for="from">{{ t('Make the class from', 'Darasa litokane na') }}</label>
            <select id="from" v-model="source" class="form-select" @change="pull"><option value="journey">{{ t('Purpose Discovery Journey (10 weeks)', 'Safari ya Kugundua Kusudi (wiki 10)') }}</option>
                <optgroup v-if="from.data.ready.length" :label="t('Ready classes, with lessons and posters', 'Madarasa yaliyo tayari, yenye masomo na picha')"><option v-for="(x, i) in from.data.ready" :key="x.ready" :value="`ready:${i}`">{{ tr(x) }}</option></optgroup>
                <optgroup v-if="from.data.training.length" :label="t('Areas of training', 'Maeneo ya mafunzo')"><option v-for="(x, i) in from.data.training" :key="i" :value="`training:${i}`">{{ tr(x) }}</option></optgroup>
                <optgroup v-if="from.data.programmes.length" :label="t('Special programmes', 'Programu maalum')"><option v-for="(x, i) in from.data.programmes" :key="x.id" :value="`programmes:${i}`">{{ tr(x) }} ({{ date(x.starts_on, x.month_only) }})</option></optgroup></select>
            <div class="form-text">{{ chosen ? t('The details below were filled in for you. Change them and add the rest.', 'Taarifa hapa chini zimejazwa. Zibadilishe na uongeze nyingine.') : t('Choose, and the form fills itself.', 'Chagua, na fomu itajijaza yenyewe.') }}</div>
            <p v-if="from.problem" class="text-danger mb-0">{{ from.problem }}</p></div>
        <div v-if="programme" class="col-12"><p class="tip mb-2">{{ t('Read more on this programme will lead visitors to this class.', 'Soma zaidi ya programu hii itampeleka mgeni kwenye darasa hili.') }}{{ ' ' }}<template v-if="chosen.class"> <b>{{ t(`It now leads to “${chosen.class}”; this class will take its place.`, `Kwa sasa inaelekea "${chosen.class}"; darasa hili litachukua nafasi yake.`) }}</b></template><template v-if="chosen.month_only"> {{ t('The programme has only a month, so choose the real day.', 'Programu ina mwezi tu, kwa hiyo chagua siku kamili.') }}</template></p>
            <div class="form-check"><input id="follow" v-model="follow" type="checkbox" class="form-check-input" @change="shape(days(chosen))"><label class="form-check-label" for="follow">{{ t('This class teaches the Purpose Discovery Journey: ten weeks, and students graduate with its certificate', 'Darasa hili linafundisha Safari ya Kugundua Kusudi: wiki kumi, na wanafunzi wanahitimu na kupata cheti chake') }}</label></div></div>
        <div class="col-md-6"><FormField name="name" :form="form" :label="t('Class name in Swahili', 'Jina la darasa kwa Kiswahili')" maxlength="120" required /></div>
        <div class="col-md-6"><FormField name="name_en" :form="form" :label="t('Class name in English', 'Jina la darasa kwa Kiingereza')" :hint="t('Empty: the Swahili name is shown in English too.', 'Ukiacha wazi: jina la Kiswahili litaonekana hata kwa Kiingereza.')" maxlength="120" /></div>
        <div class="col-md-6"><FormField name="about" type="textarea" rows="4" :form="form" :label="t('What it is about, in Swahili (visitors see it)', 'Linahusu nini, kwa Kiswahili (wageni wanaona)')" maxlength="3000" /></div>
        <div class="col-md-6"><FormField name="about_en" type="textarea" rows="4" :form="form" :label="t('What it is about, in English', 'Linahusu nini, kwa Kiingereza')" maxlength="3000" /></div>
        <template v-if="own"><div class="col-6"><FormField name="lessons" type="number" min="1" max="60" inputmode="numeric" :form="form" :label="t('Number of lessons', 'Idadi ya masomo')" :required="!form.data.topics" /></div>
            <div class="col-6"><FormField name="every" type="number" min="1" max="60" inputmode="numeric" :form="form" :label="t('Days between lessons', 'Siku kati ya masomo')" :hint="t('7 = every week, 1 = every day', '7 = kila wiki, 1 = kila siku')" required /></div>
            <div v-if="!c && !form.data.ready" class="col-12"><FormField name="topics" type="textarea" rows="4" :form="form" :label="t('Topics, one on each line (you may add them later)', 'Mada, moja kila mstari (unaweza kuongeza baadaye)')" /></div></template>
        <div class="col-12"><FormField name="undated" type="checkbox" :form="form" :label="t('The dates are not set yet (visitors see: dates to be announced)', 'Tarehe bado hazijapangwa (wageni wataona: tarehe zitatangazwa)')" /></div>
        <div v-if="!form.data.undated" class="col-md-6"><FormField name="starts_on" type="date" :form="form" :label="own ? t('Day of the first lesson', 'Siku ya somo la kwanza') : t('Day of the first week', 'Siku ya wiki ya kwanza')" :hint="t('The others follow by themselves. You can change the day of each one.', 'Mengine yanafuata yenyewe. Unaweza kubadilisha siku ya kila moja.')" required /></div>
        <div class="col-md-6"><FormField name="start_time" type="time" :form="form" :label="t('Time of the class', 'Saa ya darasa')" :hint="form.data.start_time ? clock(form.data.start_time) + '. ' + t('Each lesson opens by itself at this time.', 'Kila somo litafunguka lenyewe saa hii.') : t('Each lesson opens by itself at this time.', 'Kila somo litafunguka lenyewe saa hii.')" :required="!form.data.undated" /></div>
        <div class="col-md-6"><FormField name="teacher_id" :form="form" :label="t('Main teacher', 'Mwalimu mkuu')" :empty="t('Not chosen', 'Hajachaguliwa')" :options="people.map((p) => ({ value: p.id, label: p.name }))" /></div>
        <div v-if="store.state.centres.length" class="col-md-6"><FormField name="centre_id" :form="form" :label="t('Centre', 'Kituo')" :empty="t('Main centre', 'Kituo kikuu')" :options="store.state.centres.map((x) => ({ value: x.id, label: x.name }))" /></div>
        <div class="col-12"><FormField name="meeting_url" type="url" :form="form" :label="t('Online meeting link (if online)', 'Link ya mkutano (kama ni mtandaoni)')" placeholder="https://meet.google.com/…" :hint="t('Used for every lesson. Students see the button when the time comes. A lesson may have its own link.', 'Inatumika masomo yote. Wanafunzi wataona kitufe muda ukifika. Somo linaweza kuwa na link yake.')" /></div>
        <div class="col-12"><div class="form-label">{{ t('Picture of the class', 'Picha ya darasa') }}</div><div class="cover-in"><img v-if="cover" :src="cover" alt=""><div><div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary">{{ cover ? t('Change picture', 'Badili picha') : t('Add picture', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="own_cover" type="button" class="btn btn-sm btn-outline-danger" @click="form.data.image = null; form.data.no_image = true">{{ t('Remove', 'Ondoa') }}</button></div><div class="form-text">{{ thumbSize() }} {{ t('Without one, the picture of the first lesson is used.', 'Bila hiyo, itatumika picha ya somo la kwanza.') }}</div></div></div></div>
        <div class="col-12"><FormField name="enrolling" type="checkbox" :form="form" :label="t('Members may enrol by themselves', 'Wanachama wanaweza kujiandikisha wenyewe')" /></div>
        <div class="col-12 d-grid gap-2"><p v-if="form.problem || first" class="text-danger mb-0">{{ form.problem || first }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button><button v-if="c" type="button" class="btn btn-outline-danger" @click="emit('finish')">{{ c.is_open ? t('End the class early', 'Maliza darasa mapema') : t('Open the class again', 'Fungua darasa tena') }}</button></div>
    </form></AppModal>
</template>

<style scoped>.cover-in { display: grid; gap: .8rem; } .cover-in img { width: 100%; max-width: 280px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .6rem; } @media (min-width: 640px) { .cover-in:has(img) { grid-template-columns: 220px minmax(0, 1fr); align-items: center; } } .tip { background: var(--c-soft); border-radius: .5rem; padding: .6rem .8rem; }</style>

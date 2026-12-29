<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { act, ask, can, clockNow, me, phase, store, useForm, usePage } from '../store';
import LegalText from '../components/LegalText.vue';
import PosterView from '../components/PosterView.vue';
import ClassCard from '../components/ClassCard.vue';
import ClassForm from '../components/ClassForm.vue';
import LessonAgenda from '../components/LessonAgenda.vue';
import MeetingLink from '../components/MeetingLink.vue';
import { clock, date, lasts, named, span, t, today, tr, undated, weekday } from '../i18n';
import HelpLine from '../components/HelpLine.vue';
import Certificate from '../components/Certificate.vue';
import MaterialForm from '../components/MaterialForm.vue';
import MaterialList from '../components/MaterialList.vue';
import { shrink, thumbSize } from '../pictures';
const page = usePage('classes', { my_weeks: [], needed: 7, classes: [] });
const library = usePage('library', { items: [], uploads: null });
const people = computed(() => store.state.people ?? []);
const centre = (id) => store.state.centres.find((c) => c.id === id)?.name;
const cert = ref(null); const opened = ref({}); const listing = ref(null);
// The classes stand as covers, like the series of the library; the address keeps the one that is open, so the back button closes it.
const route = useRoute(); const router = useRouter(); const current = computed(() => page.data.classes.find((c) => c.id === Number(route.query.class)) ?? null);
const enter = (c) => router.push({ name: 'classes', query: c ? { class: c.id } : {} });
const showing = (c) => opened.value[c.id] ?? null;
const toggle = (c, w) => { opened.value = { ...opened.value, [c.id]: showing(c) === w.week ? null : w.week }; };
const taken = (c, w) => c.my_weeks.includes(w.week);
/** "Week 3" in the journey, "Lesson 3" in any other class. */
const part = (c, w, low = false) => { const x = c.kind === 'journey' ? t('Week ', 'Wiki ya ') : t('Lesson ', 'Somo la '); return (low ? x.toLowerCase() : x) + w.week; };
const titled = (c, w, l) => (/^(Week|Lesson|Wiki ya|Somo la) \d+$/.test(w[`title_${l}`]) ? '' : w[`title_${l}`]);
const shut = (w) => !w.active && !w.ended && !undated(w);
const inside = (w) => w.can_teach || w.materials !== undefined || w.agenda?.length > 0;
const mine = computed(() => page.data.my_weeks.length);
// When the time of a week comes, the server opens it; ask again so the page shows it.
const starting = computed(() => page.data.classes.some((c) => c.is_open && c.weeks.some((w) => !w.active && !w.ended && phase(w) !== 'soon')));
let asked = 0; watch([starting, clockNow], () => { if (starting.value && Date.now() - asked > 15000) { asked = Date.now(); page.reload(); } });
const state = (c) => (!c.is_open ? 'over' : c.weeks.some((w) => !w.ended && phase(w) === 'live') ? 'live' : phase(c.weeks[0]) === 'soon' ? 'soon' : 'on');
const finish = async (c) => { if (await ask(c.is_open ? (c.kind !== 'journey' ? t(`End ${named(c)} now, before its last lesson?`, `Umalize ${named(c)} sasa, kabla ya somo la mwisho?`) : t(`End ${named(c)} now, before its last week? Those with ${page.data.needed} classes or more graduate.`, `Umalize ${named(c)} sasa, kabla ya wiki ya mwisho? Wenye madarasa ${page.data.needed} au zaidi wanahitimu.`)) : t(`Open ${named(c)} again?`, `Ulifungue tena ${named(c)}?`)) && await act('PUT', `classes/${c.id}`, { ...Object.fromEntries(['name', 'centre_id', 'teacher_id', 'starts_on', 'enrolling', 'meeting_url', 'start_time', 'about', 'minutes'].map((k) => [k, c[k]])), is_open: !c.is_open })) { editing.value = false; page.reload(); } };
const after = async (promise) => { if (await promise) page.reload(); };
// ---- members
const enrol = (c) => after(act('POST', `classes/${c.id}/enrol`, { in: true }));
const leave = async (c) => { if (await ask(t(`Leave the class ${named(c)}?`, `Ujiondoe kwenye darasa ${named(c)}?`))) after(act('POST', `classes/${c.id}/enrol`, { in: false })); };
const claim = (c, w) => after(act('POST', `classes/${c.id}/weeks/${w.week}/done`, { done: !w.claimed }));
// ---- class
const timing = ref(null); const editing = ref(false); const posters = ref(null);   // { c, week }
const picking = ref(null); const pick = useForm({ ids: [] }); const q = ref('');
const openPick = (c) => { q.value = ''; pick.reset({ ids: c.students.map((s) => s.id) }); picking.value = c; };
const savePick = async () => { if (await pick.send('PUT', `classes/${picking.value.id}/students`)) { picking.value = null; page.reload(); } };
const found = computed(() => people.value.filter((p) => p.name.toLowerCase().includes(q.value.toLowerCase())));
// ---- one week
const activate = async (c, w) => {
    const early = !w.active && !w.ended && phase(w) === 'soon' && (undated(w) ? t(`${part(c, w)} has no date yet. Open it to the students now?`, `${part(c, w)} bado halina tarehe. Ulifungue kwa wanafunzi sasa?`) : t(`${part(c, w)} is planned for ${date(w.held_on)}. Open it now?`, `${part(c, w)}: siku yake ni ${date(w.held_on)}. Ufungue sasa?`));
    const empty = !w.active && !w.materials.length && !w.notes && !w.notes_en && t(`${part(c, w)} has no notes or materials yet. Open it anyway?`, `${part(c, w)}: bado hakuna maelezo wala vifaa. Ufungue hivyo hivyo?`);
    const close = w.active && (phase(w) !== 'soon' ? t(`End ${part(c, w, true)}? Everyone will see that it has ended, and students will not see its materials.`, `Umalize ${part(c, w, true)}? Kila mtu ataona mwisho wake, na wanafunzi hawataona vifaa vyake.`) : t(`Close ${part(c, w, true)}? It goes back to not open yet.`, `Ufunge ${part(c, w, true)}? Wanafunzi hawataona vifaa vyake hadi ufungue tena.`));
    if (!(early || empty || close) || await ask(early || empty || close)) after(act('POST', `classes/${c.id}/weeks/${w.week}/activate`, { active: !w.active }));
};
const setPicture = async (e, c, w) => { const f = e.target.files[0]; e.target.value = ''; const x = f && await shrink(f); if (x) after(act('PUT', `classes/${c.id}/weeks/${w.week}/picture`, { picture: x })); };
const noPicture = async (c, w) => { if (await ask(t('Remove the picture of this lesson?', 'Uondoe picha ya somo hili?'))) after(act('PUT', `classes/${c.id}/weeks/${w.week}/picture`, { picture: null })); };
const planning = ref(null); const inEnglish = ref(false); const plan = useForm({}); const lq = ref('');
const openPlan = (c, w) => { lq.value = ''; inEnglish.value = false; plan.reset({ title: titled(c, w, 'sw'), title_en: titled(c, w, 'en'), verse: w.verse, about: w.about ?? '', about_en: w.about_en ?? '', teacher_id: w.teacher_id, held_on: w.held_on, notes: w.notes ?? '', notes_en: w.notes_en ?? '', notes_private: !!w.notes_private, meeting_url: w.own_link ?? '', start_time: w.own_time ?? '', resources: w.materials.filter((m) => !m.for_class).map((m) => m.id) }); planning.value = { c, w }; };
const savePlan = async () => { for (const k of ['meeting_url', 'start_time']) plan.data[k] ||= null; if (await plan.send('PUT', `classes/${planning.value.c.id}/weeks/${planning.value.w.week}`)) { planning.value = null; page.reload(); } };
const shelf = computed(() => library.data.items.filter((r) => r.title.toLowerCase().includes(lq.value.toLowerCase())));
const adding = ref(null);
const drop = async (c, w, r) => { if (await ask(r.for_class ? t(`Remove "${r.title}"? An uploaded file is deleted.`, `Uondoe "${r.title}"? Faili lililopakiwa litafutwa.`) : t(`Take "${r.title}" out of this week? It stays in the library.`, `Uondoe "${r.title}" kwenye wiki hii? Itabaki kwenye maktaba.`))) after(act('DELETE', `classes/${c.id}/weeks/${w.week}/materials/${r.id}`)); };
const marking = ref(null); const mark = useForm({ week: 1, ids: [] });
const openMark = (c, w) => { mark.reset({ week: w.week, ids: c.students.filter((s) => s.weeks.includes(w.week) || w.claims.includes(s.id)).map((s) => s.id) }); marking.value = { c, w }; };
const saveMark = async () => { if (await mark.send('PUT', `classes/${marking.value.c.id}/week`)) { marking.value = null; page.reload(); } };
const waiting = (c, w) => (w.claims ?? []).filter((id) => { const s = c.students.find((x) => x.id === id); return s && !s.weeks.includes(w.week); }).length;
</script>

<template>
    <div class="d-grid gap-3 gap-lg-4">
        <div class="d-flex justify-content-between align-items-center gap-2"><h1 class="mb-0">{{ t('Classes', 'Madarasa') }}</h1><button v-if="can.classes" class="btn btn-primary btn-sm flex-shrink-0" @click="editing = true">+ {{ t('New class', 'Anzisha darasa') }}</button></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <section v-if="!current" class="journey"><h2 class="h4 mb-1">{{ t('Purpose Discovery Journey', 'Safari ya Kugundua Kusudi') }}</h2>
            <p class="mb-2">{{ me.completed_on ? t(`You graduated on ${date(me.completed_on)}.`, `Ulihitimu ${date(me.completed_on)}.`) : t(`Ten weeks, ten classes. Take at least ${page.data.needed} to graduate.`, `Wiki kumi, madarasa kumi. Hudhuria angalau ${page.data.needed} ili uhitimu.`) }}</p>
            <div class="steps" role="img" :aria-label="t(`${mine} classes confirmed`, `Madarasa ${mine} yamethibitishwa`)"><i v-for="n in 10" :key="n" :class="{ on: page.data.my_weeks.includes(n) }">{{ n }}</i></div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2"><b>{{ t(`${mine} of ${page.data.needed} needed`, `${mine} kati ya ${page.data.needed} yanayohitajika`) }}</b><button v-if="store.state.my_certificate" class="btn btn-sm btn-gold" @click="cert = store.state.my_certificate">{{ t('My certificate', 'Cheti changu') }}</button></div></section>

        <p v-if="page.ready && !page.data.classes.length" class="mb-0">{{ t('No class is open now. You will see it here when an administrator opens one.', 'Hakuna darasa lililofunguliwa kwa sasa. Utaliona hapa msimamizi akilifungua.') }}</p>

        <div v-if="!current" class="covers" :class="{ one: page.data.classes.length === 1 }"><ClassCard v-for="(c, i) in page.data.classes" :key="c.id" :c="c" :tone="i" :big="page.data.classes.length === 1" @open="enter(c)"><template #more><p v-if="c.enrolled" class="mb-2"><span class="badge b-ok">{{ t('You are enrolled', 'Umejiandikisha') }}</span> {{ t(`${c.my_weeks.length} of ${c.weeks.length} taken`, `Umehudhuria ${c.my_weeks.length} kati ya ${c.weeks.length}`) }}</p><p v-if="can.classes && c.weeks.some((w) => waiting(c, w))" class="mb-2"><span class="badge b-wait">{{ c.weeks.reduce((n, w) => n + waiting(c, w), 0) }} {{ t('to confirm', 'wa kuthibitisha') }}</span></p><template v-for="w in c.weeks" :key="w.week"><MeetingLink v-if="w.meeting?.online && phase(w) === 'live'" :meeting="w.meeting" class="mb-2" @due="page.reload" /></template></template><button v-if="c.is_open && !c.enrolled && c.enrolling" type="button" class="btn btn-outline-primary" :disabled="store.busy" @click="enrol(c)">{{ t('Enrol', 'Jiandikishe') }}</button></ClassCard></div>
        <div v-else><button type="button" class="btn btn-link px-0 fw-bold" @click="enter(null)">‹ {{ t('All classes', 'Madarasa yote') }}</button></div>

        <div v-for="c in current ? [current] : []" :key="c.id" class="card"><div class="card-body">
            <h2 class="card-title mb-1">{{ named(c) }} <span class="badge" :class="{ over: 'b-plain', live: 'b-no', soon: 'b-wait', on: 'b-ok' }[state(c)]">{{ { over: t('Finished', 'Limemalizika'), live: t('On now', 'Linaendelea sasa'), soon: undated(c) ? t('Dates to be announced', 'Tarehe zitatangazwa') : t('Begins ', 'Litaanza ') + date(c.starts_on), on: t('Running', 'Linaendelea') }[state(c)] }}</span> <span v-if="c.enrolled" class="badge b-ok">{{ t('You are enrolled', 'Umejiandikisha') }}</span></h2>
            <div class="text-secondary">{{ [centre(c.centre_id), c.teacher && t('Teacher: ', 'Mwalimu: ') + c.teacher, !undated(c) && (c.starts_on > today() ? t('starts ', 'linaanza ') : t('started ', 'lilianza ')) + date(c.starts_on), c.length && t('each lesson ', 'kila somo ') + lasts(c.length), c.count + ' ' + t('students', 'wanafunzi')].filter(Boolean).join(' · ') }}</div>
            <p v-if="named(c, 'about')" class="words mt-2 mb-0">{{ named(c, 'about') }}</p>
            <p v-if="can.classes && undated(c)" class="wait mt-2 mb-0">{{ t('This class has no dates yet, so nothing opens by itself. Press Set the schedule and choose the day, the date and the time. The system works out the days of all lessons, and those who joined are told.', 'Darasa hili bado halina tarehe, hivyo hakuna somo linalojifungua. Bonyeza Panga ratiba, uchague siku, tarehe na muda. Mfumo utapanga siku za masomo yote, na waliojiunga watajulishwa.') }}</p>
            <div v-if="c.enrolled && c.kind !== 'journey'" class="mt-2"><b>{{ t(`You took ${c.my_weeks.length} of ${c.weeks.length} lessons`, `Umehudhuria masomo ${c.my_weeks.length} kati ya ${c.weeks.length}`) }}</b></div>
            <div class="d-flex flex-wrap gap-2 my-3">
                <button v-if="c.is_open && !c.enrolled && c.enrolling" class="btn btn-primary" :disabled="store.busy" @click="enrol(c)">{{ t('Enrol in this class', 'Jiandikishe kwenye darasa hili') }}</button><span v-else-if="c.is_open && !c.enrolled && !can.classes" class="badge b-plain align-self-center">{{ t('Not taking new students', 'Halipokei wanafunzi wapya') }}</span>
                <template v-if="can.classes"><button class="btn btn-sm" :class="undated(c) ? 'btn-gold' : 'btn-outline-primary'" @click="timing = c">{{ undated(c) ? t('Set the schedule', 'Panga ratiba') : t('Change the schedule', 'Badili ratiba') }}</button><button class="btn btn-sm btn-outline-primary" @click="openPick(c)">{{ t('Students', 'Wanafunzi') }}</button><button class="btn btn-sm btn-outline-primary" @click="editing = c">{{ t('Edit class', 'Hariri darasa') }}</button></template>
                <button v-if="c.can_teach && c.weeks.some((w) => w.picture)" class="btn btn-sm btn-outline-primary" @click="posters = { c }">{{ t('View and download pictures', 'Ona na pakua picha') }}</button><button v-if="c.can_teach && c.students.length" class="btn btn-sm btn-outline-primary" @click="listing = listing === c.id ? null : c.id">{{ t('Progress', 'Maendeleo') }}</button></div>

            <p v-if="c.can_teach && !can.classes" class="small text-secondary">{{ t('You teach here, so you see the notes, the materials and how your students are doing. Only an administrator can change something.', 'Unafundisha hapa, hivyo unaona maelezo, vifaa na maendeleo ya wanafunzi wako. Msimamizi mkuu tu ndiye anayeweza kubadilisha kitu.') }}</p>
            <div v-if="listing === c.id" class="mb-3"><div v-for="s in c.students" :key="s.id" class="list-row"><div><b>{{ s.name }}</b> <span class="small text-secondary">{{ s.weeks.length }} / {{ c.kind === 'journey' ? page.data.needed : c.weeks.length }}</span><div class="dots flex-wrap"><i v-for="n in c.weeks.length" :key="n" :class="{ on: s.weeks.includes(n) }">{{ n }}</i></div></div><button v-if="c.kind === 'journey' && s.certificate && can.classes" class="btn btn-sm btn-gold" @click="cert = s.certificate">{{ t('Certificate', 'Cheti') }}</button></div></div>

            <article v-for="w in c.weeks" :key="w.week" class="week" :class="{ shut: shut(w), due: c.is_open && !w.ended && phase(w) === 'live' }">
                <div class="line"><component :is="w.can_teach ? 'button' : 'span'" v-if="w.picture" :type="w.can_teach ? 'button' : null" :aria-label="w.can_teach ? t('See the picture: ', 'Ona picha: ') + tr(w, 'title') : null" class="pic" @click="w.can_teach && (posters = { c, week: w.week })" :class="{ soft: shut(w) && !w.can_teach }"><img :src="t(w.picture_en ?? w.picture, w.picture)" alt="" loading="lazy"><b>{{ w.week }}</b></component><span v-else class="no" :class="{ on: w.active }">{{ w.week }}</span>
                    <div class="what"><div :class="{ blur: shut(w) && !w.can_teach }"><b>{{ tr(w, 'title') }}</b><div class="small">{{ [t(w.verse_en ?? w.verse, w.verse), w.teacher && t('Teacher: ', 'Mwalimu: ') + w.teacher].filter(Boolean).join(' · ') }}</div></div>
                        <div v-if="!undated(w)" class="small text-secondary">{{ weekday(w.held_on) }}, {{ date(w.held_on) }}<template v-if="w.start_time">, {{ span(w.start_time, c.length) }}</template><template v-if="w.online"> · {{ t('online', 'mtandaoni') }}</template></div><MeetingLink v-if="w.meeting?.online" :meeting="w.meeting" class="mt-1" @due="page.reload" />
                        <div class="d-flex flex-wrap gap-1 mt-1"><span v-if="taken(c, w)" class="badge b-ok">{{ t('Taken', 'Umehudhuria') }}</span><span v-else-if="w.claimed" class="badge b-wait">{{ t('Waiting to be confirmed', 'Inasubiri uthibitisho') }}</span><span v-if="w.ended" class="badge b-plain">{{ t('Ended', 'Limemalizika') }}</span><span v-else-if="c.is_open && phase(w) === 'live'" class="badge b-no">● {{ t('On now', 'Linaendelea sasa') }}</span><span v-else-if="phase(w) === 'held'" class="badge b-plain">{{ t('Held', 'Limefanyika') }}</span><span v-else-if="w.active || !undated(w)" class="badge b-plain">{{ w.active ? t('Opened early', 'Imefunguliwa mapema') : c.kind === 'journey' ? t('Opens by itself on its day', 'Itafunguka yenyewe siku yake') : t('Opens by itself on its day', 'Litafunguka lenyewe siku yake') }}</span><span v-if="can.classes && waiting(c, w)" class="badge b-wait">{{ waiting(c, w) }} {{ t('to confirm', 'wa kuthibitisha') }}</span></div></div>
                    <button v-if="inside(w)" class="btn btn-sm" :class="showing(c) === w.week ? 'btn-dark' : 'btn-outline-primary'" :aria-expanded="showing(c) === w.week" @click="toggle(c, w)">{{ showing(c) === w.week ? t('Hide', 'Ficha') : t('View', 'Tazama') }}</button></div>
                <p v-if="w.about" class="mb-0 mt-2 say">{{ t(w.about_en, w.about) }}</p>
                <p v-if="w.active && !inside(w)" class="small text-secondary mb-0 mt-2">{{ c.is_open && c.enrolling ? t(`Enrol to see the notes and ${w.materials_count} materials.`, `Jiandikishe uone maelezo na vifaa ${w.materials_count}.`) : t('For students of this class.', 'Kwa wanafunzi wa darasa hili.') }}</p>
                <div v-if="inside(w) && showing(c) === w.week" class="open">
                    <div v-if="can.classes" class="d-flex flex-wrap gap-2 mb-3"><button class="btn btn-sm" :class="w.active ? 'btn-outline-danger' : 'btn-gold'" :disabled="store.busy" @click="activate(c, w)">{{ w.active ? c.kind === 'journey' ? t('Close this week', 'Funga wiki hii') : t('Close this lesson', 'Funga somo hili') : w.ended ? t('Open again', 'Fungua tena') : t('Open to students', 'Fungua kwa wanafunzi') }}</button><button class="btn btn-sm btn-outline-primary" @click="openPlan(c, w)">{{ t('Plan and notes', 'Mpango na maelezo') }}</button><button class="btn btn-sm btn-outline-primary" :disabled="!library.ready" @click="adding = w">{{ t('Add material', 'Ongeza kifaa') }}</button><label class="btn btn-sm btn-outline-primary">{{ w.picture ? t('Change thumbnail', 'Badili picha ya somo') : t('Add thumbnail', 'Weka picha ya somo') }}<input type="file" accept="image/*" class="visually-hidden" @change="setPicture($event, c, w)"></label><button v-if="w.own_picture" class="btn btn-sm btn-outline-danger" @click="noPicture(c, w)">{{ t('Remove thumbnail', 'Ondoa picha') }}</button><button v-if="(w.active || phase(w) !== 'soon') && c.students.length" class="btn btn-sm btn-primary" @click="openMark(c, w)">{{ t('Confirm attendance', 'Thibitisha waliohudhuria') }}</button><p class="small text-secondary w-100 mb-0">{{ thumbSize() }}</p></div>
                    <LessonAgenda v-if="w.agenda?.length" class="mb-3" :rows="w.agenda" :start="w.start_time" />
                    <LegalText v-if="w.notes || w.notes_en" class="mb-3" :text="t(w.notes_en || w.notes, w.notes || w.notes_en)" />
                    <MaterialList :items="w.materials ?? []" :can-remove="can.classes" @remove="drop(c, w, $event)" />
                    <p v-if="w.materials && !w.notes && !w.notes_en && !w.materials.length" class="text-secondary mb-2">{{ t('No notes or materials yet.', 'Bado hakuna maelezo wala vifaa.') }}</p>
                    <button v-if="c.enrolled && w.active && !taken(c, w)" class="btn btn-sm mt-2" :class="w.claimed ? 'btn-outline-primary' : 'btn-primary'" :disabled="store.busy" @click="claim(c, w)">{{ w.claimed ? t('I have not taken it yet', 'Bado sijahudhuria') : t('I have taken this class', 'Nimehudhuria darasa hili') }}</button><p v-if="c.enrolled && w.active && w.claimed && !taken(c, w)" class="small text-secondary mb-0 mt-1">{{ t('It counts once the office confirms it.', 'Litahesabiwa ofisi ikithibitisha.') }}</p>
                </div>
            </article>
            <button v-if="c.enrolled && c.is_open" class="btn btn-link p-0 mt-3" @click="leave(c)">{{ t('Leave this class', 'Jiondoe kwenye darasa') }}</button>
        </div></div>

        <HelpLine boxed topic="classes" :words="t('Shalom, I have a question about the classes.', 'Shalom, nina swali kuhusu madarasa.')" />

        <ClassForm v-if="editing" :item="editing === true ? null : editing" :people="people" @close="editing = false" @saved="editing = false; page.reload()" @finish="finish(editing)" />

        <ClassForm v-if="timing" brief :item="timing" :people="people" @close="timing = null" @saved="timing = null; page.reload()" />

        <AppModal v-if="picking" :title="t('Students of ', 'Wanafunzi wa ') + named(picking)" @close="picking = null"><form @submit.prevent="savePick"><label class="form-label" for="sq">{{ t('Search', 'Tafuta') }}</label><input id="sq" v-model="q" type="search" class="form-control mb-2"><div v-for="p in found" :key="p.id" class="form-check py-1"><input :id="'s' + p.id" v-model="pick.data.ids" type="checkbox" class="form-check-input" :value="p.id"><label :for="'s' + p.id" class="form-check-label">{{ p.name }}</label></div><p v-if="pick.problem" class="text-danger">{{ pick.problem }}</p><button class="btn btn-primary mt-3" :disabled="pick.sending">{{ t('Save', 'Hifadhi') }} ({{ pick.data.ids.length }})</button></form></AppModal>

        <AppModal v-if="planning" wide :title="part(planning.c, planning.w)" @close="planning = null"><form class="d-grid gap-3" @submit.prevent="savePlan">
            <div class="row g-3"><div class="col-sm-6"><FormField name="title" :form="plan" :label="t('Topic in Swahili', 'Mada kwa Kiswahili')" maxlength="160" :required="planning.c.kind === 'journey'" /></div><div class="col-sm-6"><FormField name="title_en" :form="plan" :label="t('Topic in English', 'Mada kwa Kiingereza')" maxlength="160" /></div></div><FormField name="verse" :form="plan" :label="t('Scripture', 'Andiko')" maxlength="120" /><div class="row g-3"><div class="col-md-6"><FormField name="about" type="textarea" rows="3" :form="plan" :label="t('Short description in Swahili (everyone sees it)', 'Maelezo mafupi kwa Kiswahili (kila mtu anayaona)')" maxlength="600" /></div><div class="col-md-6"><FormField name="about_en" type="textarea" rows="3" :form="plan" :label="t('Short description in English', 'Maelezo mafupi kwa Kiingereza')" maxlength="600" /></div></div><FormField v-if="!undated(planning.w)" name="held_on" type="date" :form="plan" :label="t('Day', 'Siku')" required /><FormField name="teacher_id" :form="plan" :label="t('Who will teach', 'Atakayefundisha')" :empty="planning.c.teacher ? t('Main teacher: ', 'Mwalimu mkuu: ') + planning.c.teacher : t('Not chosen', 'Hajachaguliwa')" :options="people.map((p) => ({ value: p.id, label: p.name }))" />
            <div class="row g-3"><div class="col-sm-4"><FormField name="start_time" type="time" :form="plan" :label="t('Time', 'Saa')" :hint="planning.c.start_time ? t('Empty: ', 'Ukiacha wazi: ') + clock(planning.c.start_time) : undefined" /></div><div class="col-sm-8"><FormField name="meeting_url" type="url" :form="plan" :label="t('Online meeting link', 'Link ya mkutano wa mtandaoni')" placeholder="https://" :hint="planning.c.meeting_url ? t('Empty: the link of the class is used.', 'Ukiacha wazi: itatumika link ya darasa.') : t('Students see the button when the time comes.', 'Wanafunzi wataona kitufe muda ukifika.')" /></div></div>
            <div class="notes"><div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"><b>{{ t('Notes of the lesson', 'Maelezo ya somo') }}</b><div class="lang2" role="group"><button type="button" :aria-pressed="!inEnglish" @click="inEnglish = false">Kiswahili{{ plan.data.notes ? ' ✓' : '' }}</button><button type="button" :aria-pressed="inEnglish" @click="inEnglish = true">English{{ plan.data.notes_en ? ' ✓' : '' }}</button></div></div>
                <FormField :key="inEnglish" :name="inEnglish ? 'notes_en' : 'notes'" type="textarea" rows="9" :form="plan" :label="inEnglish ? t('In English', 'Kwa Kiingereza') : t('In Swahili', 'Kwa Kiswahili')" maxlength="10000" /><div class="form-text">{{ plan.data.notes_private ? t('Only the students of this class will read them.', 'Wanafunzi wa darasa hili tu ndio watakaoyasoma.') : t('Once the lesson is open, anyone can read them on the public page and is invited to register. Do not write links or phone numbers meant for students. Start a heading with ## and a list item with -', 'Somo likifunguliwa, mtu yeyote anaweza kuyasoma kwenye ukurasa wa umma na anakaribishwa kujisajili. Usiandike link au namba za wanafunzi tu. Kichwa kianze na ## na orodha ianze na -') }} {{ t('If one language is empty, the other is shown.', 'Lugha moja ikiwa wazi, itaonekana nyingine.') }}</div></div><FormField name="notes_private" type="checkbox" :form="plan" :label="t('Only students of this class may read these notes', 'Maelezo haya yasomwe na wanafunzi wa darasa hili tu')" />
            <fieldset v-if="library.data.items.length"><legend class="h6">{{ t('Use from the library', 'Tumia vilivyopo Maktaba') }}</legend><input v-if="library.data.items.length > 6" v-model="lq" type="search" class="form-control mb-2" :aria-label="t('Search the library', 'Tafuta kwenye maktaba')" :placeholder="t('Search the library', 'Tafuta kwenye maktaba')"><div class="shelf"><div v-for="r in shelf" :key="r.id" class="form-check py-1"><input :id="'r' + r.id" v-model="plan.data.resources" type="checkbox" class="form-check-input" :value="r.id"><label :for="'r' + r.id" class="form-check-label">{{ r.title }}</label></div></div></fieldset>
            <p v-if="plan.problem" class="text-danger mb-0">{{ plan.problem }}</p><button class="btn btn-primary" :disabled="plan.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <MaterialForm v-if="adding" :uploads="library.data.uploads" :week-id="adding.id" @close="adding = null" @saved="adding = null; page.reload()" />

        <AppModal v-if="marking" :title="t(`Who took ${part(marking.c, marking.w, true)}?`, `Nani amehudhuria ${part(marking.c, marking.w, true)}?`)" @close="marking = null"><form @submit.prevent="saveMark"><p class="small text-secondary">{{ t('Those who said they took it are ticked for you. Check, then save.', 'Waliosema wamehudhuria wamewekewa alama. Hakiki, kisha hifadhi.') }}</p><div v-for="s in marking.c.students" :key="s.id" class="form-check py-1"><input :id="'m' + s.id" v-model="mark.data.ids" type="checkbox" class="form-check-input" :value="s.id"><label :for="'m' + s.id" class="form-check-label">{{ s.name }} <span v-if="marking.w.claims.includes(s.id) && !s.weeks.includes(marking.w.week)" class="badge b-wait">{{ t('says they took it', 'amesema amehudhuria') }}</span></label></div><p v-if="mark.problem" class="text-danger">{{ mark.problem }}</p><button class="btn btn-primary mt-3" :disabled="mark.sending">{{ t('Confirm', 'Thibitisha') }} ({{ mark.data.ids.length }})</button></form></AppModal>
        <PosterView v-if="posters" :of="posters.c" :start="posters.week" @close="posters = null" />
        <Certificate v-if="cert" :item="cert" @close="cert = null" />
    </div>
</template>

<style scoped>
.say { max-width: 52em; line-height: 1.4; } @media (min-width: 768px) { .say { padding-left: calc(96px + .75rem); } } .wait { background: var(--c-note); border-radius: .5rem; padding: .6rem .8rem; }
.covers { display: grid; gap: 1.2rem; } @media (min-width: 640px) { .covers:not(.one) { grid-template-columns: repeat(2, minmax(0, 1fr)); } } @media (min-width: 1200px) { .covers:not(.one) { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
.lang2 { display: flex; gap: 4px; padding: 4px; border-radius: .6rem; background: var(--c-soft); } .lang2 button { min-height: 40px; padding: 0 1rem; border: 0; border-radius: .45rem; background: none; color: inherit; font-weight: 800; } .lang2 [aria-pressed='true'] { background: var(--k-gold); color: var(--k-ink); }
.journey { background: var(--k-teal); color: var(--k-cream); border-radius: .75rem; padding: 1.25rem; } .steps { display: grid; grid-template-columns: repeat(10, minmax(0, 1fr)); gap: 4px; } .steps i { text-align: center; padding: .3rem 0; border-radius: 4px; background: #3F5A62; font-style: normal; font-weight: 800; } .steps .on { background: var(--k-gold); color: var(--k-ink); }
.dots { display: flex; gap: 3px; margin-top: 4px; } .dots i { width: 24px; text-align: center; border-radius: 4px; background: var(--c-soft); font-style: normal; font-size: .85rem; font-weight: 700; } .dots .on { background: var(--k-gold); color: var(--k-ink); }
.week { border-top: 1px solid var(--bs-border-color); padding: .85rem 0; } .week.due { background: var(--c-note); margin: 0 -.6rem; padding: .85rem .6rem; } .line { display: flex; gap: .75rem; align-items: flex-start; } .what { flex: 1; min-width: 0; }
.no { flex: none; width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; font-weight: 900; background: var(--c-soft); color: var(--t-dim); } .no.on { background: var(--k-act); color: #fff; }
.pic { padding: 0; border: 0; background: none; text-align: left; position: relative; flex: none; width: 96px; aspect-ratio: 16 / 9; border-radius: .5rem; overflow: hidden; } .pic img { width: 100%; height: 100%; object-fit: cover; } .pic.soft img { filter: blur(4px); } .pic b { position: absolute; left: 4px; bottom: 4px; min-width: 1.5em; text-align: center; border-radius: .3rem; background: var(--k-gold); color: var(--k-ink); line-height: 1.4; }
.blur { filter: blur(1.1px); opacity: .62; } .open { margin-top: .85rem; padding: 1rem; border-radius: .5rem; background: var(--c-card); } .shelf { max-height: 220px; overflow: auto; }
</style>

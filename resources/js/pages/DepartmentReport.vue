<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, can, me, store, usePage } from '../store';
import { DEPARTMENT } from '../labels';
import { date, money, t, tr } from '../i18n';
import { reportTitle, usePeriod } from '../period';
import { src } from '../source';
import KpiBox from '../components/KpiBox.vue';
import PeriodPicker from '../components/PeriodPicker.vue';
/** A leader writes the part of their department. The system has already filled in the figures. */
const route = useRoute(); const q = route.query;
const period = usePeriod(['week', 'month', 'quarter', 'half', 'year'].includes(q.type) ? q.type : 'quarter'); if (q.year) { period.year.value = Number(q.year); period.number.value = Number(q.number); }
const dept = ref(Number(q.department) || me.value.department_id || store.state.departments[0]?.id);
const page = usePage(() => `department-report?${period.query.value}&department_id=${dept.value}`, null);
watch([period.query, dept], () => page.reload());
const words = reactive({}); const sending = ref(false); const errors = ref({}); const problem = ref('');
watch(() => page.data, (d) => { if (d) for (const [k] of DEPARTMENT()) words[k] = d.texts[k] ?? ''; });
const d = computed(() => page.data); const f = computed(() => d.value.figures);
const S = (kind, by) => src(kind, { ...by, department: d.value.department.id }, d.value.from, d.value.to);
const HINTS = { work: () => t('The main things the department did in this period.', 'Mambo makuu ambayo idara ilifanya kipindi hiki.'), achievements: () => t('What changed or was gained because of that work.', 'Kilichobadilika au kupatikana kutokana na kazi hizo.'), challenges: () => t('What made the work hard.', 'Kilichofanya kazi iwe ngumu.'), plans: () => t('What you will do next.', 'Mtakachofanya kipindi kijacho.'), needs: () => t('People, equipment, training or anything else.', 'Watu, vifaa, mafunzo au kingine.') };
const send = async (now) => { sending.value = true; errors.value = {}; problem.value = ''; try { await api('PUT', 'department-report', { type: d.value.type, year: d.value.year, number: d.value.number, department_id: d.value.department.id, texts: Object.fromEntries(Object.entries(words).map(([k, v]) => [k, v || null])), send: now }); await page.reload(); } catch (e) { errors.value = e.errors ?? {}; problem.value = e.message; } finally { sending.value = false; } };
</script>

<template>
    <div class="d-grid gap-4"><div><h1 class="mb-1">{{ can.admin ? t('Department reports', 'Ripoti za idara') : t('My department’s report', 'Ripoti ya idara yangu') }}</h1><p class="mb-0">{{ t('You write the words. The system adds the figures and joins everything in the KDTC report.', 'Wewe unaandika maelezo. Mfumo unaongeza takwimu na kuunganisha yote kwenye Ripoti ya KDTC.') }}</p></div>
        <div class="d-grid gap-3"><div v-if="can.admin" style="max-width: 420px"><label class="form-label" for="dr-d">{{ t('Department', 'Idara') }}</label><select id="dr-d" v-model="dept" class="form-select"><option v-for="x in store.state.departments" :key="x.id" :value="x.id">{{ tr(x) }}</option></select></div><PeriodPicker :period="period" :kinds="['week', 'month', 'quarter', 'half', 'year']" /></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="d">
            <div v-if="d.closed" class="card"><div class="card-body">{{ t('The KDTC report of this period is completed, so this can no longer be changed.', 'Ripoti ya KDTC ya kipindi hiki imekamilishwa, hivyo haiwezi kubadilishwa tena.') }}</div></div>
            <div v-else-if="d.note" class="card" style="border-left: 5px solid #a13325"><div class="card-body"><b>{{ t('Please correct:', 'Tafadhali rekebisha:') }}</b> {{ d.note }}</div></div>
            <section class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Filled in by the system', 'Imejazwa na mfumo') }}</h2><p class="text-secondary">{{ tr(d.department) }}, {{ date(d.from) }} – {{ date(d.to) }}</p>
                <div class="kpis"><KpiBox :value="f.people" :label="t('People in the team', 'Watu kwenye timu')" :src="S('team')"><template v-if="f.joined"><br>{{ t(`${f.joined} new to KDTC`, `${f.joined} wapya KDTC`) }}</template></KpiBox><KpiBox :value="f.done_count" :label="t('Tasks finished', 'Kazi zilizokamilika')" :src="S('tasks', { is: 'done' })" /><KpiBox :value="f.open" :label="t('Tasks still open', 'Kazi zilizobaki')" :src="S('tasks', { is: 'open' })"><template v-if="f.late"><br>{{ t(`${f.late} late`, `${f.late} zimechelewa`) }}</template></KpiBox><KpiBox v-if="f.served !== undefined" :value="f.served" :label="t('Duties served', 'Zamu walizohudumu')" /><KpiBox :value="money(f.spent)" :label="t('Spent', 'Imetumika')" :src="S('spent')"><template v-if="f.budget"><br>{{ t('budget of the year ', 'bajeti ya mwaka ') + money(f.budget) }}</template></KpiBox></div>
                <div v-if="f.events.length" class="mt-3"><b>{{ t('Events', 'Matukio') }}</b><ul class="mb-0"><li v-for="e in f.events" :key="e.title_sw + e.starts_on">{{ tr(e, 'title') }}, {{ date(e.starts_on, e.month_only) }}<template v-if="e.attended"> ({{ t(`${e.attended} came`, `walikuja ${e.attended}`) }})</template></li></ul></div><div v-if="f.done.length" class="mt-3"><b>{{ t('Finished tasks', 'Kazi zilizokamilika') }}</b><ul class="mb-0"><li v-for="(x, i) in f.done" :key="i">{{ x }}</li></ul></div></div></section>
            <form class="card" @submit.prevent="send(true)"><fieldset class="card-body d-grid gap-4" :disabled="d.closed || sending"><div class="d-flex flex-wrap justify-content-between gap-2"><h2 class="card-title mb-0">{{ t('Your words', 'Maelezo yako') }}</h2><span class="badge" :class="d.sent ? 'b-ok' : 'b-wait'">{{ d.sent ? t('Sent on ', 'Imetumwa ') + date(d.sent) : t('Not sent yet', 'Bado haijatumwa') }}</span></div>
                <div v-for="[k, label] in DEPARTMENT()" :key="k"><label class="form-label" :for="'dr-' + k">{{ label }}<span v-if="k === 'work'" class="star" aria-hidden="true"> *</span></label><textarea :id="'dr-' + k" v-model="words[k]" class="form-control" :class="{ 'is-invalid': errors['texts.' + k] }" rows="4" maxlength="4000"></textarea><div v-if="errors['texts.' + k]" class="invalid-feedback d-block">{{ [errors['texts.' + k]].flat()[0] }}</div><div v-else class="form-text">{{ HINTS[k]() }}</div></div>
                <p v-if="problem" class="text-danger mb-0">{{ problem }}</p>
                <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary">{{ d.sent ? t('Save the changes', 'Hifadhi mabadiliko') : t('Send to KDTC', 'Tuma KDTC') }}</button><button v-if="!d.sent" type="button" class="btn btn-outline-primary" @click="send(false)">{{ t('Save and finish later', 'Hifadhi, nitamalizia baadaye') }}</button></div><p v-if="!d.sent" class="small text-secondary mb-0">{{ t('Once sent, it appears in the ', 'Ukishatuma, itaonekana kwenye ') + reportTitle(d) }}.</p></fieldset></form></template></div>
</template>

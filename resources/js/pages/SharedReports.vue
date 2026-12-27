<script setup>
import { computed, watch } from 'vue';
import { useRoute } from 'vue-router';
import { load, usePage } from '../store';
import { date, locale, t } from '../i18n';
import { printAs, reportTitle } from '../period';
import ReportBody from '../components/ReportBody.vue';
/** KDTC reports an administrator let this member read, in the parts chosen for them. */
const route = useRoute();
const list = usePage('shared-reports', { reports: [] });
const id = computed(() => Number(route.params.id) || (list.data.reports.length === 1 ? list.data.reports[0].id : null));
const page = usePage(() => (id.value ? `shared-reports/${id.value}` : null), null);
watch(id, (now) => { page.data = null; if (now) page.reload(); });
watch(() => page.data, (d) => { if (d) load().catch(() => {}); });   // the number on the menu
</script>

<template>
    <div class="d-grid gap-4"><div class="d-print-none d-grid gap-3"><h1 class="mb-0">{{ t('Reports shared with me', 'Ripoti nilizoshirikishwa') }}</h1><p v-if="list.ready && !list.data.reports.length" class="mb-0">{{ t('No report is shared with you now.', 'Hakuna ripoti uliyoshirikishwa kwa sasa.') }}</p>
        <div v-if="list.data.reports.length > 1 || (list.data.reports.length && !page.data)" class="card"><div class="card-body"><div v-for="r in list.data.reports" :key="r.id" class="list-row"><div><b>{{ reportTitle(r) }}</b><div class="small text-secondary">{{ (r.completed_on ? t('Completed', 'Imekamilishwa') : t('Draft', 'Rasimu')) + ' · ' + t('shared on ', 'umeshirikishwa ') + date(r.shared_on) }}</div></div><span v-if="r.id === id" class="badge b-ok">{{ t('Open below', 'Iko hapa chini') }}</span><RouterLink v-else class="btn btn-sm btn-primary" :to="`/app/shared-reports/${r.id}`">{{ t('Read', 'Soma') }}</RouterLink></div></div></div>
        <p v-if="id && page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <div v-if="page.data" class="d-flex flex-wrap gap-2"><button class="btn btn-primary" @click="printAs(`KDTC ${reportTitle(page.data)}`)">{{ t('PDF or print', 'PDF au chapisha') }}</button><a class="btn btn-outline-primary" :href="`/export/shared-report/${id}.docx?lang=${locale.lang}`">{{ t('Word document', 'Hati ya Word') }}</a></div></div>
        <ReportBody v-if="page.data" :d="page.data" :parts="page.data.parts" /></div>
</template>

<script setup>
import { computed } from 'vue';
import { RESULTS, STANDING } from '../labels';
import { t } from '../i18n';
import BarList from './BarList.vue';
/** The salvation status report, in the KDTC report and the advanced analytics. s = App\Services\SalvationReport::build. The Word and Excel files say the same in AnalyticsDocument::status. */
const props = defineProps({ s: Object });
const rows = computed(() => { const s = props.s; return [[t('To follow up about salvation', 'Wa kufuatiliwa kuhusu wokovu'), s.asked], [t('of these, not members', 'kati yao, wasio wanachama'), s.visitors, true], [t('Waiting for someone to be chosen', 'Wanasubiri kupewa mtu'), s.waiting], [t('Being followed up', 'Wanafuatiliwa'), s.progress], [t('Finished by KDTC', 'Waliokamilishwa na KDTC'), s.done], [t('Members saved in this period', 'Wanachama waliookoka kipindi hiki'), s.members_saved], [t('Already saved, finished the short journey', 'Waliookoka tayari, waliomaliza Safari Fupi'), s.ends.saved], [t('Not yet saved, finished the short journey', 'Ambao bado hawajaokoka, waliomaliza Safari Fupi'), s.ends.others]]; });
</script>

<template>
    <div><table class="table"><tbody><tr v-for="[label, n, inner] in rows" :key="label"><td :class="{ 'ps-4': inner }">{{ label }}</td><td class="text-end num fw-bold">{{ n.toLocaleString('en-US') }}</td></tr></tbody></table>
        <div class="row g-4"><div class="col-sm-6 keep"><h4 class="h6">{{ t('Results of those finished', 'Matokeo ya waliokamilishwa') }}</h4><BarList v-if="s.done" :rows="s.results.map((r) => ({ label: RESULTS[r.key]?.() ?? r.key, value: r.value }))" /><p v-else class="mb-0">{{ t('None in this period.', 'Hakuna katika kipindi hiki.') }}</p></div><div class="col-sm-6 keep"><h4 class="h6">{{ t('What active members say today', 'Wanachama hai wanavyosema leo') }}</h4><BarList :rows="Object.entries(STANDING).map(([k, label]) => ({ label: label(), value: s.standing[k] }))" /></div></div></div>
</template>

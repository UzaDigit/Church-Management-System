<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { can, me, usePage } from '../store';
import { date, locale, t } from '../i18n';
import { periodName, printAs } from '../period';
import { asQuery, inWords, useDates } from '../dates';
import FilePreview from '../components/FilePreview.vue';
import LogoPages from '../components/LogoPages.vue';
import SignBox from '../components/SignBox.vue';
import Signatures from '../components/Signatures.vue';
import StatementBody from '../components/StatementBody.vue';
const dates = useDates();
const query = computed(() => asQuery(dates.value));
const page = usePage(() => `statement?${query.value}`, null);
watch(query, () => page.reload());
const s = computed(() => page.data);
const title = computed(() => (s.value.type === 'dates' ? inWords(s.value) : periodName(s.value.type, s.value.year, s.value.number)));
const saving = ref(false); const pdf = async () => { saving.value = false; await nextTick(); printAs(`KDTC ${t('financial report', 'ripoti ya fedha')} ${title.value}`); };
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 d-print-none"><h1>{{ t('Financial reports', 'Ripoti za fedha') }}</h1><button type="button" class="btn btn-primary align-self-start" :disabled="!s" @click="saving = true">{{ t('Download', 'Pakua') }}</button></div>
        <DateRange v-model="dates" />
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <article v-if="s" class="card paper"><div class="card-body p-3 p-lg-4">
            <LogoPages screen><header class="text-center pb-2 mb-3"><div><b>Kingdom Discipleship Training Centre</b><h2 class="mb-1">{{ t('Financial report', 'Ripoti ya fedha') }}: {{ title }}</h2><span v-if="s.type !== 'dates'" class="text-secondary">{{ date(s.from) }} – {{ date(s.to) }}</span></div></header>
            <p v-if="!s.finished" class="fw-bold">{{ t('This period is not over. Figures are up to ', 'Kipindi hiki hakijaisha. Takwimu ni hadi ') }}{{ date(s.made_on) }}.</p>
            <StatementBody :s="s" />
            <div class="foot"><Signatures :people="s.signatures" /><p class="small text-secondary mb-0 mt-3">{{ t('Made on', 'Imetolewa') }} {{ date(s.made_on) }}, {{ me.name }}</p></div></LogoPages>
        </div></article>
        <AppModal v-if="saving" :title="t('Download', 'Pakua')" @close="saving = false"><div class="d-grid gap-4"><p class="mb-0">{{ t('Financial report', 'Ripoti ya fedha') }}: <b>{{ title }}</b></p><SignBox v-if="can.accounting" kind="statement" :query="query" @changed="page.reload()" />
            <div class="d-grid gap-2"><FilePreview :href="`/export/statement.docx?${query}&lang=${locale.lang}`" :title="`${t('Financial report', 'Ripoti ya fedha')}: ${title}`" /><button type="button" class="btn btn-outline-primary" @click="pdf">{{ t('PDF or print', 'PDF au chapisha') }}</button><a class="btn btn-outline-primary" :href="`/export/statement.docx?${query}&lang=${locale.lang}`">{{ t('Word document', 'Hati ya Word') }}</a><a class="btn btn-outline-primary" :href="`/export/statement.csv?${query}`">Excel</a></div></div></AppModal>
    </div>
</template>

<style scoped>
.foot { break-inside: avoid; }
.paper header { border-bottom: 3px solid var(--k-gold); } .paper h2 { font-size: 1.45rem !important; }
@media print { .paper { border: 0; break-inside: auto; font-size: 10.5pt; } .paper :deep(td), .paper :deep(th) { padding-top: .22rem; padding-bottom: .22rem; } .paper .card-body { padding: 0 !important; } }
</style>

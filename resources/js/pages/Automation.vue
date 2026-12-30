<script setup>
import { computed, ref, watch } from 'vue';
import { act, useForm, usePage } from '../store';
import { moment, t } from '../i18n';
/** What the system does by itself, the backups. */
const page = usePage('automation', { daily: {}, backups: [] });
const form = useForm({ pledge_days: 7, monthly: true, backup: true });
watch(() => page.ready, (ok) => { if (!ok) return; form.reset({ ...page.data.daily }); }, { immediate: true });
const busy = ref(''); const run = async (what, url) => { busy.value = what; await act('POST', url); await page.reload(); busy.value = ''; };
const last = computed(() => page.data.backups.find((b) => b.ok)); const old = computed(() => !last.value || Date.now() - new Date(last.value.at.replace(' ', 'T')) > 48 * 36e5);
const size = (b) => (b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);
</script>

<template>
    <div class="d-grid gap-4"><h1>{{ t('Automatic work and backups', 'Kazi za kujiendesha na akiba') }}</h1><p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.ready"><div class="card"><div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2"><div><h2 class="card-title mb-1">{{ t('Backups', 'Nakala za akiba') }}</h2><p class="mb-0">{{ last ? t(`Last good one: ${moment(last.at)}, ${last.records.toLocaleString('en-US')} records.`, `Ya mwisho iliyo nzuri: ${moment(last.at)}, rekodi ${last.records.toLocaleString('en-US')}.`) : t('There is no backup yet.', 'Bado hakuna nakala.') }} <span v-if="old" class="badge b-no">{{ t('Make one now', 'Tengeneza sasa') }}</span></p></div><button class="btn btn-primary" :disabled="!!busy" @click="run('backup', 'automation/backup')">{{ busy === 'backup' ? t('Making the backup…', 'Inatengeneza nakala…') : t('Back up now', 'Tengeneza nakala sasa') }}</button></div>
            <p class="small text-secondary">{{ t('One is made each day, then read back to check it. They are kept for two weeks, and one for each month for half a year. Each file is locked, and opens only with this system’s own key (APP_KEY or APP_SECRET on the server). Keep that key in a safe place. Library videos and documents are not in the backup.', 'Moja inatengenezwa kila siku, kisha inasomwa tena kuikagua. Zinatunzwa kwa wiki mbili, na moja ya kila mwezi kwa nusu mwaka. Kila faili limefungwa, na linafunguka kwa ufunguo wa mfumo huu tu (APP_KEY au APP_SECRET kwenye seva). Tunza ufunguo huo mahali salama. Video na hati za maktaba hazimo kwenye nakala.') }}</p>
            <div v-for="b in page.data.backups.slice(0, 20)" :key="b.id" class="list-row"><div><b>{{ moment(b.at) }}</b><div class="small text-secondary">{{ b.ok ? `${size(b.bytes)} · ${t('records', 'rekodi')} ${b.records.toLocaleString('en-US')}` : b.problem }}</div></div><a v-if="b.ok" class="btn btn-sm btn-outline-primary" :href="`/export/backup/${b.id}`">{{ t('Download', 'Pakua') }}</a><span v-else class="badge b-no">{{ t('Failed', 'Imeshindikana') }}</span></div></div></div>

        <form class="card" @submit.prevent="form.send('PUT', 'automation')"><div class="card-body d-grid gap-3"><h2 class="card-title mb-0">{{ t('Done by itself each day', 'Inayofanyika yenyewe kila siku') }}</h2><p class="small text-secondary mb-0">{{ t('It starts with the first visit of the day.', 'Inaanza mtu wa kwanza anapofungua mfumo siku hiyo.') }}</p>
            <div style="max-width: 340px"><FormField name="pledge_days" type="number" min="0" max="60" :form="form" :label="t('Remind of a pledge, days before', 'Kumbusha ahadi, siku kabla')" :hint="t('0 = no reminder. Each pledge once.', '0 = bila kikumbusho. Kila ahadi mara moja.')" required /></div>
            <FormField name="monthly" type="checkbox" :form="form" :label="t('Send last month’s totals to those who see the finances', 'Tuma jumla za mwezi uliopita kwa wanaoona fedha')" /><FormField name="backup" type="checkbox" :form="form" :label="t('Make a backup every day', 'Tengeneza nakala ya akiba kila siku')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><div><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></div></div></form></template>
    </div>
</template>

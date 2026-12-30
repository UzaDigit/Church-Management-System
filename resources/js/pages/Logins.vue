<script setup>
import { computed, ref } from 'vue';
import { isOn, seenWords } from '../chat';
import { usePage } from '../store';
import { moment, t } from '../i18n';
import { inside, useDates } from '../dates';
import { map, place } from '../places';
/** Where each member last used KDTC, on what, and when. For administrators. */
const page = usePage('logins', []); const dates = useDates(); const q = ref(''); const where = ref(null); const one = ref(null); const past = usePage(() => one.value && `logins/${one.value.id}`, []);
const show = (r) => { past.data = []; past.ready = false; one.value = r; past.reload(); };
const towns = computed(() => { const n = {}; for (const r of page.data) if (r.last) { const k = place(r.last); n[k] = (n[k] ?? 0) + 1; } return Object.entries(n).sort((a, b) => b[1] - a[1]); });
const rows = computed(() => { const w = q.value.trim().toLowerCase(); return page.data.filter((r) => inside(dates.value, r.last?.at) && (!w || r.name.toLowerCase().includes(w)) && (!where.value || (where.value === '-' ? !r.last : r.last && place(r.last) === where.value))); });
const now = computed(() => page.data.filter((r) => isOn(r.id)).length); const never = computed(() => page.data.filter((r) => !r.last).length);
</script>

<template>
    <div class="d-grid gap-4"><h1 class="mb-0">{{ t('Where members log in', 'Wanapoingilia wanachama') }}</h1>
        <div class="kpis"><div><b>{{ now }}</b><span>{{ t('Online now', 'Wapo mtandaoni sasa') }}</span></div><div><b>{{ page.data.length - never }}</b><span>{{ t('Used KDTC in the last 90 days', 'Wametumia KDTC siku 90 zilizopita') }}</span></div><div><b>{{ towns.length }}</b><span>{{ t('Places', 'Maeneo') }}</span></div></div>
        <p class="mb-0">{{ t('GPS: the area where the phone was, about 1 km, from members who allowed it. Approximate: found from the internet only, and on mobile data it often shows Dar es Salaam even when the member is elsewhere.', 'GPS: eneo simu ilipokuwa, kama km 1, kwa wanachama walioruhusu. Makadirio: imepatikana kwa intaneti tu, na kwa bando mara nyingi inaonyesha Dar es Salaam hata akiwa mkoa mwingine.') }}</p>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <div class="card"><div class="card-body"><div class="filters mb-3"><input v-model="q" type="search" class="form-control" :placeholder="t('Search by name', 'Tafuta kwa jina')" :aria-label="t('Search by name', 'Tafuta kwa jina')"><select v-model="where" class="form-select" :aria-label="t('Place', 'Mahali')"><option :value="null">{{ t('All places', 'Maeneo yote') }}</option><option v-for="[k, n] in towns" :key="k" :value="k">{{ k }} ({{ n }})</option><option v-if="never" value="-">{{ t('No record yet', 'Bado hakuna rekodi') }} ({{ never }})</option></select></div>
            <DateRange v-model="dates" class="mb-2" :label="t('Last used KDTC', 'Ametumia KDTC mara ya mwisho')" /><p class="mb-2">{{ t(`People: ${rows.length}`, `Watu: ${rows.length}`) }}</p>
            <div v-for="r in rows" :key="r.id" class="list-row"><div><b>{{ r.name }}</b> <span v-if="isOn(r.id)" class="badge b-ok">{{ t('online', 'yupo mtandaoni') }}</span><div>{{ r.last ? place(r.last) : t('No record yet', 'Bado hakuna rekodi') }} <template v-if="r.last?.gps"><span class="badge b-ok">GPS</span> <a :href="map(r.last)" target="_blank" rel="noopener">{{ t('Map', 'Ramani') }}</a></template><span v-else-if="r.last?.country" class="badge b-plain">{{ t('Approximate', 'Makadirio') }}</span></div><div class="small text-secondary">{{ [r.last?.device, r.last && moment(r.last.at), !isOn(r.id) && seenWords(r)].filter(Boolean).join(' · ') }}</div><div v-if="r.region" class="small text-secondary">{{ t('Registered in', 'Alijisajili akiwa') }} {{ r.region }}</div></div><button v-if="r.last" type="button" class="btn btn-sm btn-outline-primary" @click="show(r)">{{ t('Earlier ones', 'Za awali') }}</button></div>
            <p v-if="page.ready && !rows.length" class="mb-0">{{ t('Nobody was found.', 'Hakuna aliyepatikana.') }}</p></div></div>
        <p class="small text-secondary mb-0"><a href="https://db-ip.com/" target="_blank" rel="noopener">IP Geolocation by DB-IP</a> · <a href="https://www.geonames.org/" target="_blank" rel="noopener">GeoNames</a></p>
        <AppModal v-if="one" :title="one.name" @close="one = null"><div v-for="(x, i) in past.data" :key="i" class="list-row"><div><b>{{ place(x) }}</b> <template v-if="x.gps"><span class="badge b-ok">GPS</span> <a :href="map(x)" target="_blank" rel="noopener">{{ t('Map', 'Ramani') }}</a></template> <span class="badge b-plain">{{ x.kind === 'login' ? t('Logged in', 'Aliingia') : t('Came back', 'Alirudi') }}</span><div class="small text-secondary">{{ x.device ?? '–' }}</div></div><span class="small">{{ moment(x.at) }}</span></div><p v-if="!past.ready" class="mb-0">{{ t('Opening…', 'Inafungua…') }}</p><p class="small text-secondary mt-3 mb-0">{{ t('Kept for 90 days.', 'Zinatunzwa kwa siku 90.') }}</p></AppModal>
    </div>
</template>

<style scoped>.filters { display: grid; gap: .6rem; } @media (min-width: 700px) { .filters { grid-template-columns: 1fr 1fr; } }</style>

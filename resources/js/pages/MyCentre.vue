<script setup>
import { computed, ref, watch } from 'vue';
import { usePage } from '../store';
import { date, money, monthShort, t } from '../i18n';
import { IN } from '../charts';
import ColumnChart from '../components/ColumnChart.vue';
/** One partner centre: its people, classes and figures. Its leader sees it, and administrators see each centre. */
const which = ref(null); const q = ref(''); const all = ref(false);
const page = usePage(() => `my-centre${which.value ? `?centre=${which.value}` : ''}`, null);
watch(which, () => { all.value = false; page.reload(); });
const d = computed(() => page.data); const f = computed(() => d.value.figures);
const boxes = computed(() => [[f.value.members, t('Members', 'Wanachama')], [f.value.new, t('Joined this year', 'Waliojiunga mwaka huu')], [f.value.came, t('Came in the last 30 days', 'Waliohudhuria siku 30 zilizopita')], [f.value.graduates, t('Graduates', 'Wahitimu')], [f.value.classes, t('Open classes', 'Madarasa yaliyo wazi')], [f.value.waiting, t('Waiting for approval', 'Wanasubiri kuidhinishwa')], ...(f.value.given === undefined ? [] : [[money(f.value.given), t('Given this year', 'Michango mwaka huu')]])]);
const people = computed(() => { const w = q.value.trim().toLowerCase(); return d.value.people.filter((p) => p.name.toLowerCase().includes(w)); });
const wa = (p) => `https://wa.me/${p.replace(/\D/g, '')}`;
</script>

<template>
    <div class="d-grid gap-4"><p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="d"><div class="d-flex flex-wrap justify-content-between align-items-end gap-2"><div><h1 class="mb-0">{{ d.centre.name }}</h1><p class="text-secondary mb-0">{{ [d.centre.church, d.centre.region, d.centre.leader && t('Leader: ', 'Kiongozi: ') + d.centre.leader].filter(Boolean).join(' · ') }}</p></div><select v-if="d.centres.length > 1" class="form-select" style="width: auto" :aria-label="t('Centre', 'Kituo')" :value="d.centre.id" @change="which = Number($event.target.value)"><option v-for="c in d.centres" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
            <div class="kpis"><div v-for="(b, i) in boxes" :key="i"><b>{{ b[0] }}</b><span>{{ b[1] }}</span></div></div>
            <div class="card"><div class="card-body"><h2 class="card-title mb-2">{{ t('New members, twelve months', 'Wanachama wapya, miezi kumi na miwili') }}</h2><ColumnChart unit="" :rows="d.months.map((m) => ({ label: monthShort(m.month), title: date(m.month + '-01', true), values: [m.n] }))" :series="[{ name: t('New members', 'Wanachama wapya'), color: IN }]" /></div></div>
            <div v-if="d.classes.length" class="card"><div class="card-body"><h2 class="card-title">{{ t('Classes', 'Madarasa') }}</h2><div v-for="c in d.classes" :key="c.id" class="list-row"><div><b>{{ t(c.name_en || c.name, c.name) }}</b><div class="small text-secondary">{{ date(c.starts_on) }} · {{ t(`${c.students} students`, `wanafunzi ${c.students}`) }}</div></div><span class="badge" :class="c.is_open ? 'b-ok' : 'b-plain'">{{ c.is_open ? t('Open', 'Liko wazi') : t('Ended', 'Limeisha') }}</span></div></div></div>
            <div class="card"><div class="card-body"><h2 class="card-title">{{ t('Members', 'Wanachama') }}</h2><input v-if="d.people.length > 8" v-model="q" type="search" class="form-control mb-2" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Name', 'Jina')">
                <div v-for="p in people.slice(0, all ? undefined : 30)" :key="p.id" class="list-row"><div><b>{{ p.name }}</b> <span v-if="p.graduated" class="badge b-ok">{{ t('Graduate', 'Mhitimu') }}</span><div class="small text-secondary">{{ t(`${p.weeks}/10 classes`, `madarasa ${p.weeks}/10`) }} · {{ p.last ? t('last came ', 'alihudhuria mwisho ') + date(p.last) : t('has not come yet', 'bado hajahudhuria') }}</div></div><div class="d-flex gap-2"><a class="btn btn-sm btn-outline-primary" :href="`tel:${p.phone}`">{{ t('Call', 'Piga') }}</a><a class="btn btn-sm btn-outline-primary" :href="wa(p.phone)" target="_blank" rel="noopener">WhatsApp</a></div></div>
                <p v-if="!people.length" class="mb-0">{{ d.people.length ? t('Nobody found.', 'Hakuna aliyepatikana.') : t('No members yet. People choose this centre when they register.', 'Bado hakuna wanachama. Watu huchagua kituo hiki wanapojisajili.') }}</p><button v-if="people.length > 30 && !all" class="btn btn-outline-primary mt-2" @click="all = true">{{ t('Show all', 'Onyesha wote') }}</button></div></div></template>
    </div>
</template>

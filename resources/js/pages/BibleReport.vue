<script setup>
import Reach from '../components/Reach.vue';
import { computed, ref } from 'vue';
import { act, api, say, usePage } from '../store';
import { STATE, nameOf, spread } from '../bible';
import { date, t } from '../i18n';
import { IN } from '../charts';
import BibleProgress from '../components/BibleProgress.vue';
import { src } from '../source';
import ColumnChart from '../components/ColumnChart.vue';
/** Who is reading the whole Bible and how far they are: together, and one by one. */
const page = usePage('bible/report', { rows: [], weeks: [], all: 1189 });
const q = ref(''); const status = ref(''); const shown = ref(50); const one = ref(null);
const n = (s) => page.data.rows.filter((r) => r.status === s).length; const plans = computed(() => page.data.rows.filter((r) => r.status !== 'none'));
const ORDER = { finished: 0, on_time: 1, behind: 1, stopped: 1, none: 2 };
const rows = computed(() => page.data.rows.filter((r) => (!status.value || r.status === status.value) && r.name.toLowerCase().includes(q.value.toLowerCase())).sort((a, b) => ORDER[a.status] - ORDER[b.status] || (b.read ?? 0) - (a.read ?? 0) || a.name.localeCompare(b.name)));
const average = computed(() => (plans.value.length ? Math.round((plans.value.reduce((s, r) => s + r.percent, 0) / plans.value.length) * 10) / 10 : 0));
const chapters = computed(() => page.data.rows.reduce((s, r) => s + (r.read ?? 0), 0));
const week = computed(() => page.data.weeks.at(-1) ?? { chapters: 0, people: 0 });
const sixLater = (day) => { const x = new Date(`${day}T12:00:00Z`); x.setUTCDate(x.getUTCDate() + 6); return x.toISOString().slice(0, 10); };
const chart = (weeks) => weeks.map((w) => ({ label: date(w.from).replace(/ \d{4}$/, ''), title: t('Week of ', 'Wiki ya ') + date(w.from), values: [w.chapters] }));
const say1 = (r) => (r.status === 'none' ? t('Has not started a calendar', 'Hajaanza kalenda') : [t(`${r.read} of 1,189 chapters`, `Sura ${r.read} kati ya 1,189`), r.last_on ? t('last read ', 'alisoma mwisho ') + date(r.last_on) : t('nothing read yet', 'bado hajasoma')].join(' · '));
const open = async (r) => { try { one.value = { status: r.status, ...(await api('GET', `bible/report/${r.id}`)) }; } catch (e) { say(e.message); } };
const books = computed(() => { if (!one.value) return []; const read = new Set(one.value.chapters); return spread(one.value.books).map((b) => { let k = 0; for (let c = b.from; c <= b.to; c++) if (read.has(c)) k++; return { ...b, k }; }); });
const remind = async (who) => { await act('POST', 'bible/remind', { who }); };
</script>

<template>
    <div class="d-grid gap-4"><div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Bible reading report', 'Ripoti ya kusoma Biblia') }}</h1><a class="btn btn-outline-primary" href="/export/bible.csv">{{ t('Download for Excel', 'Pakua kwa Excel') }}</a></div><p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.ready"><div class="kpis"><div><b>{{ plans.length }}/{{ page.data.rows.length }}</b><span>{{ t('Have a plan to read it all', 'Wana mpango wa kuimaliza') }}</span></div><div><b>{{ n('finished') }}</b><span>{{ t('Finished', 'Wamemaliza') }}</span></div><div><b>{{ average }}%</b><span>{{ t('Average progress', 'Wastani wa maendeleo') }}</span></div><div><b>{{ chapters.toLocaleString('en-US') }}</b><span>{{ t('Chapters read now', 'Sura zilizosomwa') }}</span></div><div><b>{{ week.people }}</b><span>{{ t('Read this week', 'Wamesoma wiki hii') }}</span></div></div>
            <div class="card"><div class="card-body"><h2 class="card-title">{{ t('Chapters read each week', 'Sura zilizosomwa kila wiki') }}</h2><ColumnChart :rows="chart(page.data.weeks)" :series="[{ name: t('Chapters', 'Sura'), color: IN, src: (i) => src('chapters', {}, page.data.weeks[i].from, sixLater(page.data.weeks[i].from)) }]" unit="" /></div></div>
            <div class="d-flex flex-wrap gap-2"><button v-if="n('none')" class="btn btn-sm btn-outline-primary" @click="remind('none')">{{ t(`Invite the ${n('none')} without a plan`, `Waalike ${n('none')} wasio na mpango`) }}</button><button v-if="n('behind') + n('stopped')" class="btn btn-sm btn-outline-primary" @click="remind('late')">{{ t(`Encourage the ${n('behind') + n('stopped')} who are behind or stopped`, `Watie moyo ${n('behind') + n('stopped')} waliochelewa au kusimama`) }}</button></div>
            <div class="card"><div class="card-body"><input v-model="q" type="search" class="form-control mb-2" :aria-label="t('Search', 'Tafuta')" :placeholder="t('Name', 'Jina')"><div class="d-flex flex-wrap gap-2 mb-2"><button class="btn btn-sm" :class="!status ? 'btn-dark' : 'btn-outline-primary'" @click="status = ''">{{ t('All', 'Wote') }}</button><button v-for="(s, k) in STATE" :key="k" class="btn btn-sm" :class="status === k ? 'btn-dark' : 'btn-outline-primary'" @click="status = k">{{ s[1]() }} ({{ n(k) }})</button></div>
                <component :is="r.status === 'none' ? 'div' : 'button'" v-for="r in rows.slice(0, shown)" :key="r.id" class="person" @click="r.status !== 'none' && open(r)"><span class="who"><b>{{ r.name }}</b><span class="small text-secondary">{{ say1(r) }}</span><span v-if="r.status !== 'none'" class="rail"><i :style="{ width: r.percent + '%' }"></i></span></span><span class="text-end"><b v-if="r.status !== 'none'" class="d-block fs-5">{{ r.percent }}%</b><span class="badge" :class="STATE[r.status][0]">{{ STATE[r.status][1]() }}</span></span></component>
                <p v-if="!rows.length" class="mb-0">{{ t('Nobody here.', 'Hakuna mtu hapa.') }}</p><button v-if="rows.length > shown" class="btn btn-outline-primary mt-3" @click="shown += 100">{{ t('Show more', 'Onyesha zaidi') }}</button><p class="small text-secondary mt-3 mb-0">{{ t('Counted from what members mark as read themselves. "Behind" is 3 days or more after their calendar; "stopped" is 14 days without reading.', 'Inahesabiwa kutokana na alama ambazo wanachama wanaweka wenyewe. "Amechelewa" ni siku 3 au zaidi nyuma ya kalenda yake; "amesimama" ni siku 14 bila kusoma.') }}</p></div></div></template>

        <AppModal v-if="one" :title="one.name" @close="one = null"><div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><span class="badge align-self-center" :class="STATE[one.status][0]">{{ STATE[one.status][1]() }}</span><Reach :phone="one.phone" :name="one.name" /></div><BibleProgress :p="one" />
            <dl><template v-for="f in [[t('Began', 'Alianza'), date(one.since)], [t('Calendar ends', 'Kalenda inaisha'), date(one.ends_on)], [t('Expected to finish at this pace', 'Atamaliza kwa kasi hii'), one.expected_on && date(one.expected_on)], [t('Days behind', 'Siku alizochelewa'), one.late > 0 && !one.finished_on ? one.late : null], [t('Chapters a day (4 weeks)', 'Sura kwa siku (wiki 4)'), one.pace], [t('Days in a row', 'Siku mfululizo'), one.streak], [t('Last read', 'Alisoma mwisho'), one.last_on && date(one.last_on)], [t('Whole Bible finished', 'Amemaliza Biblia nzima'), one.times ? t(`${one.times} times`, `mara ${one.times}`) : null]].filter((x) => x[1] !== null && x[1] !== undefined)" :key="f[0]"><dt>{{ f[0] }}</dt><dd>{{ f[1] }}</dd></template></dl>
            <h3 class="h5 mt-4">{{ t('Each week', 'Kila wiki') }}</h3><ColumnChart :rows="chart(one.weeks)" :series="[{ name: t('Chapters', 'Sura'), color: IN }]" unit="" />
            <h3 class="h5 mt-4">{{ t('Books begun', 'Vitabu alivyoanza') }}</h3><div v-for="b in books.filter((x) => x.k)" :key="b.i" class="d-flex justify-content-between border-top py-2"><span>{{ nameOf(b) }}</span><b>{{ b.k === b.chapters ? '✓ ' : '' }}{{ b.k }}/{{ b.chapters }}</b></div><p v-if="!one.read" class="mb-0">{{ t('Nothing read yet.', 'Bado hajasoma.') }}</p></AppModal>
    </div>
</template>

<style scoped>.person { display: flex; align-items: center; gap: 1rem; width: 100%; padding: .75rem 0; border: 0; border-top: 1px solid var(--bs-border-color); background: none; color: inherit; text-align: left; } .who { flex: 1; min-width: 0; } .who b, .who span { display: block; } .rail { height: 8px; margin-top: .4rem; border-radius: 4px; background: var(--c-soft); overflow: hidden; } .rail i { display: block; height: 100%; background: var(--k-act); } dl { display: grid; grid-template-columns: 3fr 2fr; margin: 1.25rem 0 0; } dt, dd { margin: 0; padding: .45rem 0; border-top: 1px solid var(--bs-border-color); } dt { font-weight: 500; color: var(--t-dim); } dd { font-weight: 700; text-align: right; }</style>

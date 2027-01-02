<script setup>
import { computed, ref } from 'vue';
import { usePage } from '../store';
import { date, dayName, t, tr } from '../i18n';
import ProgrammeEditor from './ProgrammeEditor.vue';
/** Every programme on the public page, with its words one press away. */
const page = usePage('public/programmes', { weekly: [], special: [] });
const editing = ref(null);
const groups = computed(() => [[t('Every week', 'Kila wiki'), page.data.weekly], [t('Special programmes', 'Programu maalum'), page.data.special]].filter((g) => g[1].length));
const when = (p) => (p.weekday === undefined ? date(p.starts_on, p.month_only) : `${t('Every', 'Kila')} ${dayName(p.weekday)}`);
const letters = (p) => (tr(p, 'about') ?? '').split(/\s+/).filter(Boolean).length;
const saved = async () => { editing.value = null; await page.reload(); };
</script>

<template>
    <div id="programmes" class="card"><div class="card-body"><h2 class="card-title">{{ t('Programmes', 'Programu') }}</h2><p class="small text-secondary">{{ t('The words, picture and coordinator visitors see. “This week” on the public page comes from the events calendar by itself; change days and times there.', 'Maneno, picha na mratibu wanaoonekana kwa wageni. “Wiki hii” ya ukurasa wa umma inatoka kwenye Kalenda ya matukio yenyewe; badili siku na saa huko.') }}</p>
        <template v-for="[title, rows] in groups" :key="title"><h3 class="h5 mt-3 mb-1">{{ title }}</h3><ul class="list-unstyled mb-0"><li v-for="p in rows" :key="p.id" class="d-flex align-items-center justify-content-between gap-3 py-2 border-top"><div><b class="d-block">{{ tr(p, 'title') }}</b><span class="small text-secondary">{{ [when(p), t(`${letters(p)} words`, `maneno ${letters(p)}`), p.picture ? null : t('no picture', 'haina picha'), p.coordinator ? null : t('no coordinator', 'haina mratibu')].filter(Boolean).join(' · ') }}</span></div><button type="button" class="btn btn-sm btn-primary flex-shrink-0" @click="editing = p">{{ t('Change', 'Badili') }}</button></li></ul></template></div>
        <ProgrammeEditor v-if="editing" :key="editing.id" :programme="editing" @close="editing = null" @saved="saved" /></div>
</template>

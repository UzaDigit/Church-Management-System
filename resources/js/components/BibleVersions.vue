<script setup>
import { act, usePage } from '../store';
import { t } from '../i18n';
/** The administrator chooses which Bibles the members may read. */
const page = usePage('bible/versions', []);
const flip = async (v) => { const on = page.data.filter((x) => (x.key === v.key ? !v.on : x.on)).map((x) => x.key); await act('PUT', 'bible/versions', { on }); page.reload(); };
</script>

<template>
    <div class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('Bibles to read', 'Biblia za kusoma') }}</h2><p class="small text-secondary">{{ t('Members choose among those that are on. Only versions whose owners allow it can be here. The Union Version and Habari Njema need written permission from the Bible Society of Tanzania.', 'Wanachama wanachagua kati ya zilizowashwa. Zinaweza kuwepo zile tu ambazo wamiliki wake wameruhusu. Union Version na Habari Njema zinahitaji kibali cha maandishi cha Chama cha Biblia cha Tanzania.') }}</p>
        <p v-if="page.problem" class="text-danger">{{ page.problem }}</p>
        <div v-for="v in page.data" :key="v.key" class="list-row"><div class="form-check form-switch"><input :id="`bv-${v.key}`" type="checkbox" role="switch" class="form-check-input" :checked="v.on" @change="flip(v)"><label :for="`bv-${v.key}`" class="form-check-label ps-2"><b>{{ v.name }}</b><span class="d-block small text-secondary">{{ v.lang === 'sw' ? 'Kiswahili' : 'English' }} · {{ t(v.en, v.sw) }}</span></label></div></div></div></div>
</template>

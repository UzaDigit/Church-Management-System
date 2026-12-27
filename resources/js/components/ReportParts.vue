<script setup>
import { computed } from 'vue';
import { t } from '../i18n';
/** Ticks for the parts of the KDTC report. all = [{ key, sw, en, money }] */
const props = defineProps({ all: Array });
const model = defineModel({ type: Array });
const keys = computed(() => props.all.map((p) => p.key));
const flip = (key) => { model.value = keys.value.filter((k) => (k === key ? !model.value.includes(k) : model.value.includes(k))); };
const open = computed(() => props.all.filter((p) => !p.money).map((p) => p.key));
const same = (list) => list.length === model.value.length && list.every((k) => model.value.includes(k));
</script>

<template>
    <div class="d-grid gap-3"><div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-sm" :class="same(keys) ? 'btn-dark' : 'btn-outline-primary'" @click="model = [...keys]">{{ t('The whole report', 'Ripoti nzima') }}</button><button type="button" class="btn btn-sm" :class="same(open) ? 'btn-dark' : 'btn-outline-primary'" @click="model = [...open]">{{ t('Without money', 'Bila fedha') }}</button><button type="button" class="btn btn-sm btn-outline-primary" @click="model = []">{{ t('Clear all', 'Ondoa zote') }}</button></div>
        <div class="ticks"><label v-for="p in all" :key="p.key" :class="{ on: model.includes(p.key) }"><input type="checkbox" class="form-check-input" :checked="model.includes(p.key)" @change="flip(p.key)"><span>{{ t(p.en, p.sw) }}</span></label></div>
        <p v-if="!model.includes('finance')" class="small text-secondary mb-0">{{ t('Without the finances, amounts are also taken out of the summary and the projects. Words you wrote yourself stay as they are, so check that they do not mention amounts.', 'Bila sehemu ya fedha, viwango vya fedha vinaondolewa pia kwenye muhtasari na miradi. Maneno uliyoandika mwenyewe yanabaki yalivyo, hivyo hakikisha hayataji kiasi cha fedha.') }}</p></div>
</template>

<style scoped>
.ticks { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 250px), 1fr)); gap: .5rem; } label { display: flex; align-items: center; gap: .7rem; min-height: 46px; padding: .5rem .8rem; border: 1px solid var(--bs-border-color); border-radius: .5rem; cursor: pointer; line-height: 1.25; } label.on { border-color: var(--t-act); background: var(--c-soft); font-weight: 700; } input { flex: none; margin: 0; }
</style>

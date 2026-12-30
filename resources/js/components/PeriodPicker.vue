<script setup>
import { computed } from 'vue';
import { t } from '../i18n';
const props = defineProps({ period: Object, kinds: Array });
const { type, year, number, choose, move, choices, years } = props.period;
const NAMES = { week: () => t('Weekly', 'Wiki'), month: () => t('Monthly', 'Mwezi'), quarter: () => t('Quarterly', 'Robo mwaka'), half: () => t('Six months', 'Miezi sita'), year: () => t('Yearly', 'Mwaka') };
const list = computed(() => props.kinds.map((k) => [k, NAMES[k]()]));
</script>

<template>
    <div class="d-flex flex-wrap gap-2 d-print-none">
        <div class="d-flex flex-wrap gap-2"><button v-for="[k, label] in list" :key="k" class="btn" :class="type === k ? 'btn-dark' : 'btn-outline-primary'" @click="choose(k)">{{ label }}</button></div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <button class="btn btn-outline-primary" :aria-label="t('Previous period', 'Kipindi kilichopita')" @click="move(-1)">‹</button>
            <select v-if="type !== 'year'" v-model="number" class="form-select w-auto" :aria-label="t('Period', 'Kipindi')"><option v-for="c in choices" :key="c.value" :value="c.value">{{ c.label }}</option></select>
            <select v-model="year" class="form-select w-auto" :aria-label="t('Year', 'Mwaka')"><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select>
            <button class="btn btn-outline-primary" :aria-label="t('Next period', 'Kipindi kinachofuata')" @click="move(1)">›</button>
        </div>
    </div>
</template>

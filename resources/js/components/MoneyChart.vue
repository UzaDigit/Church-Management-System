<script setup>
import { computed } from 'vue';
import { store } from '../store';
import { monthShort, t } from '../i18n';
const rows = computed(() => store.state.reports.months);
const top = computed(() => Math.max(1, ...rows.value.flatMap((r) => [r.in, r.out])));
</script>

<template>
    <div>
        <p class="small mb-2"><b style="color: var(--k-act)">■</b> {{ t('In', 'Mapato') }} &nbsp; <b style="color: var(--k-gold)">■</b> {{ t('Out', 'Matumizi') }} (TZS)</p>
        <div v-for="r in rows" :key="r.month" class="chart-row">
            <b>{{ monthShort(r.month) }}</b>
            <i :style="{ width: (r.in / top) * 100 + '%' }"></i><span class="num">{{ r.in.toLocaleString('en-US') }}</span>
            <i class="out" :style="{ width: (r.out / top) * 100 + '%' }"></i><span class="num">{{ r.out.toLocaleString('en-US') }}</span>
        </div>
    </div>
</template>

<style scoped>
.chart-row { display: grid; grid-template-columns: 44px minmax(0, 1fr) 92px; gap: 3px 10px; align-items: center; margin-bottom: 12px; font-size: .95rem; }
.chart-row b { grid-row: span 2; } .chart-row i { display: block; height: 13px; border-radius: 0 4px 4px 0; background: var(--k-act); } .chart-row i.out { background: var(--k-gold); } .chart-row span { text-align: right; }
</style>

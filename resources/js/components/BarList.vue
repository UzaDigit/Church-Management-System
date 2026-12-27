<script setup>
import { computed } from 'vue';
import { IN } from '../charts';
import { t } from '../i18n';
// rows: [{ label, value, note, limit }]; limit draws the bar against a budget or goal
const props = defineProps({ rows: Array, money: Boolean, color: { type: String, default: IN } });
const list = computed(() => props.rows.filter((r) => r.value || r.limit));
const top = computed(() => Math.max(1, ...list.value.map((r) => r.value)));
const width = (r) => Math.min(100, (r.value / (r.limit || top.value)) * 100);
const show = (v) => (props.money ? 'TZS ' : '') + v.toLocaleString('en-US');
</script>

<template>
    <div>
        <div v-for="r in list" :key="r.label" class="mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-1"><span>{{ r.label }}</span><b class="num">{{ show(r.value) }}</b></div>
            <div class="track"><i :style="{ width: width(r) + '%', background: color }"></i></div>
            <div v-if="r.note" class="small" :class="r.limit && r.value > r.limit ? 'text-danger fw-bold' : 'text-secondary'">{{ r.note }}</div>
        </div>
        <p v-if="!list.length" class="text-secondary mb-0">{{ t('No figures for this period yet.', 'Bado hakuna takwimu za kipindi hiki.') }}</p>
    </div>
</template>

<style scoped>.track { height: 12px; border-radius: 0 4px 4px 0; background: var(--c-track); overflow: hidden; } .track i { display: block; height: 100%; border-radius: 0 4px 4px 0; }</style>

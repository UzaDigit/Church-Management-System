<script setup>
import { computed } from 'vue';
import { IN } from '../charts';
import { t } from '../i18n';
import { openSource } from '../source';
// rows: [{ label, value, note, limit, src or press }]; limit draws the bar against a budget or goal
const props = defineProps({ rows: Array, money: Boolean, color: { type: String, default: IN } });
const list = computed(() => props.rows.filter((r) => r.value || r.limit));
const top = computed(() => Math.max(1, ...list.value.map((r) => r.value)));
const width = (r) => Math.min(100, (r.value / (r.limit || top.value)) * 100);
const show = (v) => (props.money ? 'TZS ' : '') + v.toLocaleString('en-US');
</script>

<template>
    <div class="bars">
        <component :is="r.src || r.press ? 'button' : 'div'" v-for="r in list" :key="r.label" :type="r.src || r.press ? 'button' : null" class="bar" :class="{ opens: r.src || r.press }" @click="r.press ? r.press() : openSource(r.src, r.label)"><div class="line"><span>{{ r.label }}<i v-if="r.src || r.press" class="go" aria-hidden="true">›</i></span><span class="figure"><small v-if="r.note" :class="r.limit && r.value > r.limit ? 'text-danger fw-bold' : 'text-secondary'">{{ r.note }}</small><b class="num">{{ show(r.value) }}</b></span></div>
            <div class="track"><i :style="{ width: width(r) + '%', background: color }"></i></div></component>
        <p v-if="!list.length" class="empty">{{ t('No figures for this period yet.', 'Bado hakuna takwimu za kipindi hiki.') }}</p>
    </div>
</template>

<style scoped>
.bar { display: block; width: 100%; padding: 0; border: 0; background: none; color: inherit; text-align: left; } .bars { display: grid; gap: .8rem; align-content: start; } .line { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: 0 .8rem; margin-bottom: .2rem; line-height: 1.3; } .figure { display: inline-flex; align-items: baseline; gap: .6rem; margin-left: auto; } small { font-size: .9rem; }
.track { height: 10px; border-radius: 0 4px 4px 0; background: var(--c-track); overflow: hidden; } .track i { display: block; height: 100%; border-radius: 0 4px 4px 0; }
</style>

<script setup>
import { computed } from 'vue';
import { t } from '../i18n';
import HowScored from './HowScored.vue';
import { lang, LEVELS, level, overall, ranked } from '../growth';
/** The member's own summary: what is strong, where to grow and what to do. */
const props = defineProps({ check: Object, before: Object, areas: Array, advice: Object });
const list = computed(() => ranked(props.check.areas, props.areas));
const mean = computed(() => overall(props.check.areas));
const change = computed(() => (props.before ? Math.round((mean.value - overall(props.before.areas)) * 10) / 10 : null));
const strong = computed(() => list.value.filter((r) => level(r.value) === 'strong').reverse().slice(0, 3));
const grow = computed(() => list.value.filter((r) => level(r.value) !== 'strong').slice(0, 3));
const names = (rows) => rows.map((r) => r.name).join(', ');
const pages = { library: () => t('Open the Library', 'Fungua Maktaba'), prayer: () => t('Open prayer requests', 'Fungua Maombi'), activities: () => t('Open the calendar', 'Fungua Kalenda'), profile: () => t('Open my profile', 'Fungua wasifu wangu'), testimonies: () => t('Open testimonies', 'Fungua Shuhuda'), classes: () => t('Open classes', 'Fungua Madarasa') };
const opening = computed(() => ({
    low: t('Thank you for being honest. That is where growth begins. Start with one small step, and do not walk alone.', 'Asante kwa kuwa mkweli. Hapo ndipo ukuaji unapoanzia. Anza na hatua moja ndogo, na usitembee peke yako.'),
    mid: t('You are growing. Keep what is going well, and give more attention to the areas below.', 'Unakua. Endelea na yanayokwenda vizuri, na zingatia zaidi maeneo yaliyo hapa chini.'),
    strong: t('Thank God for how far you have come. Keep going, and help someone else to grow.', 'Mshukuru Mungu kwa ulipofika. Endelea, na umsaidie mtu mwingine kukua.'),
}[level(mean.value)]));
</script>

<template>
    <div class="d-grid gap-3">
        <div><p class="mb-2">{{ opening }}</p>
            <p class="mb-0"><b>{{ t('Overall:', 'Kwa ujumla:') }}</b> <span class="num">{{ mean }} / 5</span> <span class="badge" :class="LEVELS[level(mean)][0]">{{ LEVELS[level(mean)][1]() }}</span><template v-if="change"> · {{ change > 0 ? t(`up ${change} since last time`, `imepanda ${change} tangu mara iliyopita`) : t(`down ${-change} since last time`, `imeshuka ${-change} tangu mara iliyopita`) }}</template></p>
            <p v-if="strong.length" class="mb-0"><b>{{ t('Strong in:', 'Uko imara kwenye:') }}</b> {{ names(strong) }}</p></div>
        <template v-if="grow.length"><h3 class="h5 mb-0">{{ t('Where to grow, and what to do', 'Maeneo ya kukua, na la kufanya') }}</h3>
            <div v-for="r in grow" :key="r.key" class="step"><div class="d-flex flex-wrap align-items-center gap-2"><b>{{ r.name }}</b><span class="num small">{{ r.value }} / 5</span><span class="badge" :class="LEVELS[level(r.value)][0]">{{ LEVELS[level(r.value)][1]() }}</span></div>
                <ul class="mb-1 mt-1"><li v-for="x in lang(advice[r.key][level(r.value)])" :key="x">{{ x }}</li></ul><div class="small"><b>{{ t('Read:', 'Soma:') }}</b> {{ lang(advice[r.key].verse) }} · <RouterLink :to="{ name: advice[r.key].page }">{{ pages[advice[r.key].page]() }}</RouterLink></div></div></template>
        <div v-if="strong.length" class="step"><b>{{ t('Use your strength: ', 'Tumia uimara wako: ') }}{{ strong[0].name }}</b><ul class="mb-0 mt-1"><li v-for="x in lang(advice[strong[0].key].strong)" :key="x">{{ x }}</li></ul></div>
        <p v-if="check.next_step" class="words mb-0"><b>{{ t('My next step:', 'Hatua yangu inayofuata:') }}</b> {{ check.next_step }}</p>
        <HowScored kind="growth" :areas="check.areas" />
        <p class="small text-secondary mb-0">{{ t('This comes from your own answers. It does not measure your worth before God or your salvation.', 'Hii inatokana na majibu yako mwenyewe. Haipimi thamani yako mbele za Mungu wala wokovu wako.') }}</p>
    </div>
</template>

<style scoped>.step { border-top: 1px solid var(--bs-border-color); padding-top: .75rem; } ul { padding-left: 1.2rem; }</style>

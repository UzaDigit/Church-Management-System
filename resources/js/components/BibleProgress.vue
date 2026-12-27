<script setup>
import { t } from '../i18n';
/** How much of the Bible is read: all, Old and New Testament. */
defineProps({ p: Object });
const n = (v) => v.toLocaleString('en-US');
</script>

<template>
    <div><div class="d-flex align-items-end gap-3"><b class="big">{{ p.percent }}%</b><span class="pb-1">{{ t(`${n(p.read)} of 1,189 chapters`, `Sura ${n(p.read)} kati ya 1,189`) }}<br>{{ p.left ? t(`${n(p.left)} left`, `Zimebaki ${n(p.left)}`) : t('The whole Bible', 'Biblia nzima') }}</span></div>
        <div v-for="[l, v, all] in [[t('Old Testament', 'Agano la Kale'), p.old, 929], [t('New Testament', 'Agano Jipya'), p.new, 260]]" :key="l" class="mt-3"><div class="d-flex justify-content-between"><span>{{ l }}</span><b class="num">{{ v }}/{{ all }}</b></div><div class="line" role="img" :aria-label="`${l}: ${v}/${all}`"><i :style="{ width: (v / all) * 100 + '%' }"></i></div></div></div>
</template>

<style scoped>.big { font-size: clamp(54px, 12vw, 84px); font-weight: 900; line-height: .9; color: var(--gold, var(--k-act)); } .line { height: 12px; border-radius: 6px; background: var(--rail, var(--c-soft)); overflow: hidden; } .line i { display: block; height: 100%; min-width: 0; background: var(--gold, var(--k-act)); }</style>

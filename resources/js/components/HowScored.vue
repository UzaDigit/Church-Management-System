<script setup>
import { computed } from 'vue';
import { t } from '../i18n';
import { overall } from '../growth';
import { rule } from '../labels';
import { me } from '../store';
/** For administrators only: KDTC keeps its way of scoring to itself. How a result is worked out, in plain words, with the person's own numbers when there are some. The rules are in Growth*, GrowthCheck and CallingScore. */
const props = defineProps({ kind: String, areas: Object, scores: Array, office: Boolean });
const mine = computed(() => Object.values(props.areas ?? {}).filter(Boolean));
const list = computed(() => (props.kind === 'growth' ? [
    t('Each of the 16 statements is answered from 1 (never) to 5 (always). There are 8 areas with 2 statements each.', 'Kila sentensi kati ya 16 inajibiwa kuanzia 1 (kamwe) hadi 5 (daima). Kuna maeneo 8, kila moja lina sentensi 2.'),
    t('Area = (first answer + second answer) ÷ 2. For example 4 and 3 give 3.5.', 'Eneo = (jibu la kwanza + jibu la pili) ÷ 2. Mfano 4 na 3 ni 3.5.'),
    mine.value.length ? t(`Overall = all areas added ÷ their number. Yours: (${mine.value.join(' + ')}) ÷ ${mine.value.length} = ${overall(props.areas)}.`, `Kwa ujumla = jumla ya maeneo yote ÷ idadi yake. Yako: (${mine.value.join(' + ')}) ÷ ${mine.value.length} = ${overall(props.areas)}.`) : t('Overall = all 8 areas added ÷ 8.', 'Kwa ujumla = jumla ya maeneo 8 ÷ 8.'),
    t(`Level: below ${rule('growth_low')} needs help; from ${rule('growth_low')} is growing; ${rule('growth_strong')} and above is strong.`, `Kiwango: chini ya ${rule('growth_low')} inahitaji msaada; kuanzia ${rule('growth_low')} inakua; ${rule('growth_strong')} na zaidi ni imara.`),
    t('Growth = overall now − overall last time.', 'Ukuaji = matokeo ya jumla ya sasa − ya mara iliyopita.'),
    props.office && t(`Someone needs attention when the overall is below ${rule('growth_low')}, or any area is ${rule('growth_area')} or less, or the overall fell by ${rule('growth_drop')} or more.`, `Mtu anahitaji kuangaliwa matokeo ya jumla yakiwa chini ya ${rule('growth_low')}, au eneo lolote likiwa ${rule('growth_area')} au chini, au yakishuka kwa ${rule('growth_drop')} au zaidi.`),
] : [
    t('Each of the 21 statements is answered from 1 (strongly disagree) to 5 (strongly agree). There are 7 areas with 3 statements each.', 'Kila sentensi kati ya 21 inajibiwa kuanzia 1 (sikubali kabisa) hadi 5 (nakubali kabisa). Kuna maeneo 7, kila moja lina sentensi 3.'),
    t('Percent of an area = (the three answers added ÷ 15) × 100. For example 5, 5 and 4 give 14 ÷ 15 = 93%.', 'Asilimia ya eneo = (jumla ya majibu matatu ÷ 15) × 100. Mfano 5, 5 na 4 ni 14 ÷ 15 = 93%.'),
    t('The highest percent is the first focus, and the next is the second.', 'Asilimia ya juu zaidi ni mkazo wa kwanza, na inayofuata ni wa pili.'),
    t('Because the lowest answer is 1, the lowest percent is 20%, not 0%.', 'Kwa kuwa jibu la chini ni 1, asilimia ya chini kabisa ni 20%, si 0%.'),
    t('When percents are equal, neither comes before the other. Someone who knows you well helps you to see which fits.', 'Asilimia zikilingana, hakuna lililo mbele ya jingine. Anayekufahamu vizuri atakusaidia kuona linalokufaa.'),
    t('Heart, abilities and experiences do not change the percent. They show where to begin.', 'Moyo, ujuzi na uliyopitia havibadilishi asilimia. Vinaonyesha mahali pa kuanzia.'),
]).filter(Boolean));
</script>

<template><details v-if="me?.role === 'admin'" class="how d-print-none"><summary>{{ t('How is this worked out?', 'Hii inahesabiwaje?') }}</summary><ul><li v-for="x in list" :key="x">{{ x }}</li></ul></details></template>

<style scoped>.how summary { min-height: 44px; display: flex; align-items: center; font-weight: 700; color: var(--t-act); cursor: pointer; } .how summary::before { content: '+'; display: inline-block; width: 1.3rem; font-weight: 900; } .how[open] summary::before { content: '−'; } .how ul { padding-left: 1.3rem; margin-bottom: 0; } .how li { margin-bottom: .3rem; overflow-wrap: anywhere; }</style>

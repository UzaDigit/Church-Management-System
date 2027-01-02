<script setup>
import { computed } from 'vue';
import { can, me } from '../store';
import { t } from '../i18n';
import { MENU_ICONS as M } from '../menuIcons';
import Icon from './Icon.vue';
/**
 * The large buttons of a leader: the six things this person does most, out of what they are allowed to do.
 * The order of the list is the order of the buttons, so a new permission only needs its line here. The administrator has them on Overview, every other leader on Home.
 */
const emit = defineEmits(['announce']);
const tiles = computed(() => { const c = can.value; const own = c.department && (c.admin || me.value.department_id); return [
    [c.finance, 'finance', t('Record a gift', 'Rekodi mchango'), { new: 1 }],
    [c.finance, 'expenses', t('Pay expenses', 'Lipa matumizi')],
    [c.members, 'members', t('Add a member', 'Ongeza mwanachama'), { new: 1 }],
    [c.attendance, 'attendance', t('Attendance', 'Mahudhurio')],
    [c.activities, 'plan-events', t('Add an event', 'Ongeza tukio'), { new: 1 }],
    [c.classes, 'class-comparison', t('Tests', 'Majaribio')],
    [c.announce || own, 'announce', t('Announce', 'Weka tangazo')],
    [c.guides, 'home-groups', t('Group meeting', 'Mkutano wa kikundi')],
    [c.teaches, 'classes', t('Teach a class', 'Fundisha darasa')],
    [c.care, 'care', t('Follow up', 'Ufuatiliaji')],
    [own, 'tasks', t('Give a task', 'Toa kazi'), { new: 1 }],
    [own && !c.finance, 'expenses', t('Request money', 'Omba fedha'), { new: 1 }],
    [c.accounting, 'accounting', t('Accounting', 'Uhasibu')],
    [c.seeFinance, 'accounts', t('Accounts', 'Akaunti')],
    [c.seeFinance, 'statement', t('Money reports', 'Ripoti za fedha')],
    [c.absences, 'absence-list', t('Not attending', 'Watakaokosa')],
    [c.care, 'mentors', t('Mentors', 'Walezi')],
    [c.centre && !c.admin, 'my-centre', t('My centre', 'Kituo changu')],
    [c.testimonies, 'testimonies', t('Testimonies', 'Shuhuda')],
    [c.library, 'library', t('Library', 'Maktaba')],
    [c.gallery, 'gallery', t('Pictures', 'Picha')],
    [c.assets, 'assets', t('Property', 'Mali')],
    [c.seeReport, 'kdtc-report', t('KDTC report', 'Ripoti ya KDTC')],
    [c.bible, 'bible-report', t('Bible reading', 'Usomaji wa Biblia')],
    [c.giftings, 'giftings', t('Giftings', 'Vipawa')],
].filter(([open]) => open).slice(0, 6); });
</script>

<template><nav v-if="tiles.length" class="tiles" :aria-label="t('Quick buttons of leaders', 'Vitufe vya haraka vya viongozi')"><template v-for="[, to, label, query] in tiles" :key="label"><button v-if="to === 'announce'" type="button" @click="emit('announce')"><Icon name="announce" :size="21" />{{ label }}</button><RouterLink v-else :to="{ name: to, query }"><Icon :svg="M[to]" :size="21" />{{ label }}</RouterLink></template></nav></template>

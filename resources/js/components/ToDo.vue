<script setup>
import { computed } from 'vue';
import Icon from './Icon.vue';
import { store } from '../store';
import { named, t } from '../i18n';
import { useMenu } from '../menu';
import { MENU_ICONS } from '../menuIcons';
/** What waits for this person, each in one line that opens the right page. It reads the numbers of the menu, so nothing is counted twice. lead: only the work of leaders. */
const props = defineProps({ lead: Boolean });
const { groups } = useMenu();
const WORDS = {
    bible: () => t('Read today’s Bible portion', 'Soma Biblia ya leo'), growth: () => t('Check your spiritual growth', 'Jitathmini ukuaji wako wa kiroho'), roster: (n) => t(`Answer: will you serve? (${n})`, `Jibu: je, utahudumu? (${n})`),
    tasks: (n) => t(`Your tasks: ${n}`, `Kazi zako: ${n}`), classes: () => t('Something new in your classes', 'Kuna jipya kwenye madarasa yako'), 'home-groups': () => t('Write the last meeting of your group', 'Andika mkutano uliopita wa kikundi chako'),
    'sign-reports': (n) => t(`Reports to sign: ${n}`, `Ripoti za kusaini: ${n}`), 'shared-reports': (n) => t(`New reports for you: ${n}`, `Ripoti mpya kwako: ${n}`), testimonies: (n) => t(`Testimonies to review: ${n}`, `Shuhuda za kukagua: ${n}`),
    attendance: (n) => t(`Confirm who took a class: ${n}`, `Thibitisha waliohudhuria darasa: ${n}`), 'absence-list': (n) => t(`New: will not attend, ${n}`, `Wapya watakaokosa: ${n}`), care: (n) => t(`People to follow up: ${n}`, `Watu wa kufuatilia: ${n}`), mentors: (n) => t(`Waiting for a mentor: ${n}`, `Wanaosubiri mlezi: ${n}`),
    members: (n) => t(`Requests to join: ${n}`, `Maombi ya uanachama: ${n}`), partners: (n) => t(`Churches to answer: ${n}`, `Makanisa ya kujibu: ${n}`), 'chat-admin': (n) => t(`Reported messages: ${n}`, `Ujumbe ulioripotiwa: ${n}`), finance: (n) => t(`Contributions to confirm: ${n}`, `Michango ya kuthibitisha: ${n}`), expenses: (n) => t(`Expenses to approve or pay: ${n}`, `Matumizi ya kuidhinisha au kulipa: ${n}`),
};
const rows = computed(() => [
    ...(props.lead ? [] : (store.state.my_tests ?? []).map((x) => ({ key: `t${x.id}`, icon: MENU_ICONS['class-test'], words: x.pre ? t(`Take this Pre-Test: ${named(x)}`, `Fanya Jaribio la Awali: ${named(x)}`) : t(`Take the test: ${named(x)}`, `Fanya jaribio: ${named(x)}`), to: { name: x.pre ? 'class-pretest' : 'class-test', params: { id: x.id } } }))),
    ...groups.value.flatMap((g) => g.items.filter((i) => i.n && i.to !== 'chat' && (!props.lead || g.lead || i.to === 'testimonies')).map((i) => ({ key: i.to, icon: MENU_ICONS[i.to], words: WORDS[i.to]?.(i.n) ?? `${i.label}: ${i.n}`, to: { name: i.to } }))),
]);
</script>

<template>
    <section class="card"><div class="card-body"><h2 class="card-title mb-1">{{ lead ? t('Waiting for you', 'Yanayokusubiri') : t('What to do now', 'Cha kufanya sasa') }}</h2>
        <p v-if="!rows.length" class="mb-0">{{ t('Nothing is waiting. Well done!', 'Hakuna kinachosubiri. Hongera!') }}</p>
        <RouterLink v-for="r in rows" :key="r.key" class="do" :to="r.to"><span class="sign"><Icon :svg="r.icon" :size="20" /></span><b>{{ r.words }}</b><i aria-hidden="true">›</i></RouterLink></div></section>
</template>

<style scoped>
.do { display: flex; align-items: center; gap: .85rem; min-height: 48px; padding: .3rem 0; color: inherit; text-decoration: none; line-height: 1.25; } .do + .do { border-top: 1px solid var(--bs-border-color); } .do b { flex: 1; min-width: 0; } .do i { font-style: normal; font-size: 1.25rem; color: var(--t-act); } .sign { flex: none; display: grid; place-items: center; width: 34px; height: 34px; border-radius: .7rem; background: var(--c-note); color: var(--t-act); } .do:hover b { text-decoration: underline; }
</style>

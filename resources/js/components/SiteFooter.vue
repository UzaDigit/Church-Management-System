<script setup>
import { computed } from 'vue';
import { clockNow, store } from '../store';
import { hourLines, openNow } from '../hours';
import { TOPICS } from '../labels';
import HelpLine from './HelpLine.vue';
import Icon from './Icon.vue';
import { t } from '../i18n';
/** Location, contacts, help with registering, and the policies. Empty details are left out. */
const c = computed(() => store.state.public.contact);
const wa = (n, words) => `https://wa.me/${n.replace(/\D/g, '')}?text=${encodeURIComponent(words)}`;
const nice = (n) => n.replace(/^\+255(\d{3})(\d{3})(\d{3})$/, '0$1 $2 $3');
const socials = computed(() => [['Facebook', c.value.facebook], ['Instagram', c.value.instagram], ['YouTube', c.value.youtube]].filter((x) => x[1]));
const hours = computed(() => hourLines(c.value.week)); const isOpen = computed(() => openNow(c.value.week, clockNow.value));
const reach = computed(() => c.value.phone || c.value.whatsapp || c.value.email || socials.value.length);
</script>

<template>
    <footer id="contacts" class="foot"><div class="container-xl"><div class="cols" :class="{ many: c.lines.length }">
        <section><div class="d-flex align-items-center gap-3 mb-2"><img src="/logo.png" alt="" width="60" height="60"><b class="name">Kingdom Discipleship Training Centre</b></div>
            <template v-if="c.address || hours.length"><h2>{{ t('Where we are', 'Tulipo') }}</h2><p v-if="c.address" class="words">{{ t(c.address_en || c.address, c.address) }}</p><p v-if="c.map"><a :href="c.map" target="_blank" rel="noopener noreferrer">{{ t('Open the map', 'Fungua ramani') }}</a></p><template v-if="hours.length"><h2>{{ t('Office hours', 'Saa za ofisi') }}</h2><p v-for="l in hours" :key="l.days" class="mb-1">{{ l.days }}<br><b>{{ l.time }}</b></p><p class="state"><i :class="{ on: isOpen }" aria-hidden="true"></i>{{ isOpen ? t('Open now', 'Iko wazi sasa') : t('Closed now', 'Imefungwa sasa') }}</p></template></template></section>
        <section v-if="reach"><h2>{{ t('Contacts', 'Mawasiliano') }}</h2><ul><li v-if="c.phone"><a :href="`tel:${c.phone}`" :aria-label="t('Call ', 'Piga simu ') + nice(c.phone)"><Icon name="phone" class="me-2" />{{ nice(c.phone) }}</a></li><li v-if="c.whatsapp"><a :href="wa(c.whatsapp, 'Shalom KDTC')" target="_blank" rel="noopener" :aria-label="'WhatsApp ' + nice(c.whatsapp)"><Icon name="whatsapp" class="me-2" />{{ nice(c.whatsapp) }}</a></li><li v-if="c.email"><a :href="`mailto:${c.email}`">{{ c.email }}</a></li></ul><div v-if="socials.length" class="social"><a v-for="s in socials" :key="s[0]" :href="s[1]" target="_blank" rel="noopener noreferrer" :aria-label="s[0]" :title="s[0]"><Icon :name="s[0].toLowerCase()" :size="22" /></a></div></section>
        <section><h2>{{ t('Help with joining', 'Msaada wa kujiunga') }}</h2><ol><li>{{ t('Fill in the registration form with your phone number.', 'Jaza fomu ya kujisajili kwa namba yako ya simu.') }}</li><li>{{ t('Wait for KDTC to approve you.', 'Subiri KDTC ikuidhinishe.') }}</li><li>{{ t('Log in with your phone number and password.', 'Ingia kwa namba ya simu na nenosiri lako.') }}</li></ol>
            <HelpLine v-if="!c.lines.length" topic="join" :words="t('Shalom, I need help to register as a KDTC member.', 'Shalom, naomba msaada wa kujisajili kuwa mwanachama wa KDTC.')" /></section>
        <section v-if="c.lines.length"><h2>{{ t('Support', 'Namba za msaada') }}</h2><ul><li v-for="(l, i) in c.lines" :key="i"><b>{{ l.topic === 'other' ? l.label : TOPICS[l.topic]() }}</b><template v-if="l.name"> · {{ l.name }}</template><br><a v-if="l.call" :href="`tel:${l.phone}`"><Icon name="phone" class="me-2" />{{ nice(l.phone) }}</a><span v-else>{{ nice(l.phone) }}</span><template v-if="l.whatsapp"> · <a :href="wa(l.phone, 'Shalom KDTC')" target="_blank" rel="noopener"><Icon name="whatsapp" class="me-1" />WhatsApp</a></template></li></ul></section>
        <section class="links"><h2>{{ t('Links', 'Viungo') }}</h2><ul><li><RouterLink to="/about">{{ t('About KDTC', 'Kuhusu KDTC') }}</RouterLink></li><li><RouterLink to="/register">{{ t('Become a member', 'Jiunge uwe mwanachama') }}</RouterLink></li><li><RouterLink to="/partner">{{ t('Request partnership or training', 'Omba ushirika au mafunzo') }}</RouterLink></li><li><RouterLink to="/terms">{{ t('Terms and conditions', 'Vigezo na masharti') }}</RouterLink></li><li><RouterLink to="/privacy">{{ t('Privacy policy', 'Sera ya faragha') }}</RouterLink></li></ul></section>
    </div><p class="end">© {{ new Date().getFullYear() }} KDTC</p></div></footer>
</template>

<style scoped>
.state { display: flex; align-items: center; gap: .5rem; margin-top: .5rem; } .state i { width: 10px; height: 10px; border-radius: 50%; background: #9aa9a5; } .state .on { background: #4cc38a; }
.social { display: flex; gap: .6rem; margin-top: .7rem; } .social a { width: 46px; height: 46px; padding: 0; display: grid; place-items: center; border-radius: 50%; background: #ffffff1a; } .social a:hover { background: #ffffff33; }
.foot { background: var(--k-deep); color: var(--k-soft); padding: 2.6rem 0 1.4rem; } .cols { display: grid; gap: 2rem; } .name { color: var(--k-cream); font-size: 1.25rem; line-height: 1.15; }
h2 { font-size: 1.2rem; color: var(--k-gold); margin: .4rem 0 .6rem; } p { margin: 0 0 .5rem; } ul { list-style: none; padding: 0; margin: 0; } ol { padding-left: 1.2rem; margin: 0 0 .6rem; } li { padding: .2rem 0; overflow-wrap: anywhere; } a { color: var(--k-cream); display: inline-block; padding: .2rem 0; } .end { border-top: 1px solid #3f6970; margin: 2rem 0 0; padding-top: 1rem; }
li > a:has(.icon) { display: inline-flex; align-items: center; } section > div + h2, section > p + h2 { margin-top: 1.1rem; } .foot :deep(.help > b) { width: 100%; } .foot :deep(.help) { gap: .5rem; margin-top: .9rem; } .foot :deep(.help a) { padding: .4rem .85rem; }
@media (min-width: 576px) { .cols { grid-template-columns: repeat(2, minmax(0, 1fr)); } } @media (min-width: 860px) { .cols { grid-template-columns: 1.15fr .85fr 1.45fr 1fr; } .cols.many { grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); } }
@media (max-width: 575px) { .foot { padding-top: 2rem; } .cols { gap: 1.7rem; } .cols > section + section { border-top: 1px solid #2f525a; padding-top: 1.3rem; } .links ul { display: grid; grid-template-columns: 1fr 1fr; gap: .2rem 1rem; } }
</style>

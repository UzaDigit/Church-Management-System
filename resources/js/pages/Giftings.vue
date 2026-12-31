<script setup>
import Reach from '../components/Reach.vue';
import { computed, ref } from 'vue';
import { act, can, department, store, usePage } from '../store';
import { date, locale, money, t, tr } from '../i18n';
import { IN } from '../charts';
import { lang } from '../growth';
import CallingResult from '../components/CallingResult.vue';
import FilePreview from '../components/FilePreview.vue';
import SignBox from '../components/SignBox.vue';
const real = usePage('calling/members', { categories: {}, tags: {}, members: [], missing: [], everyone: false });
const trial = usePage('calling/members?sample=1', { categories: {}, tags: {}, members: [], missing: [], everyone: false });
const example = ref(false); const page = computed(() => (example.value ? trial : real));
const gift = ref(''); const second = ref(false); const heart = ref(''); const ability = ref(''); const dept = ref(null); const q = ref('');
const who = ref(null); const place = ref(null);
const saving = ref(false); const all = computed(() => `/export/giftings.docx?lang=${locale.lang}${example.value ? '&sample=1' : ''}`); const one = computed(() => `/export/calling/${who.value.result.id}.docx?lang=${locale.lang}`);
const title = (k) => lang(page.value.data.categories[k].title); const tag = (g, k) => lang(page.value.data.tags[g][k]);
const counts = computed(() => Object.keys(page.value.data.categories).map((k) => ({ key: k, n: page.value.data.members.filter((m) => m.result.primary === k).length })).sort((a, b) => b.n - a.n));
const most = computed(() => Math.max(1, ...counts.value.map((c) => c.n)));
const rows = computed(() => page.value.data.members.filter((m) => (!gift.value || m.result.primary === gift.value || (second.value && m.result.secondary === gift.value)) && (!heart.value || m.result.heart.includes(heart.value)) && (!ability.value || m.result.abilities.includes(ability.value))
    && (dept.value === null || (m.department_id ?? 0) === dept.value) && m.name.toLowerCase().includes(q.value.toLowerCase())));
const filtered = computed(() => gift.value || heart.value || ability.value || dept.value !== null || q.value);
const clear = () => { gift.value = heart.value = ability.value = q.value = ''; dept.value = null; second.value = false; };
const show = (on) => { clear(); example.value = on; };
const openFree = async () => { if (await act('POST', `calling/open/${who.value.id}`)) { who.value = null; real.reload(); } };
const view = (m) => { who.value = m; place.value = m.department_id; };
const move = async () => { const u = store.state.members.find((x) => x.id === who.value.id); const body = Object.fromEntries(['centre_id', 'position', 'weeks_completed', 'status'].map((k) => [k, u[k]])); if (await act('PUT', `members/${u.id}`, { ...body, position: 'member', department_id: place.value })) { who.value = null; real.reload(); } };
</script>

<template>
    <div class="d-grid gap-4">
        <div><h1>{{ t('Members’ giftings', 'Vipawa vya wanachama') }}</h1><p class="mb-0">{{ page.data.everyone || !page.ready ? t('Use this to place people in teams, mentorship and leadership. Talk with each person before deciding.', 'Itumie kuwapanga watu kwenye timu, ulezi na uongozi. Zungumza na kila mtu kabla ya kuamua.') : t('Members of your department. Talk with each person before giving a role.', 'Wanachama wa idara yako. Zungumza na kila mtu kabla ya kumpa jukumu.') }}</p></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <template v-if="page.ready">
            <div v-if="example" class="sample"><b>{{ t('Example.', 'Mfano.') }}</b> {{ t('Twelve invented members, to show how this page works. Nothing here is saved.', 'Wanachama 12 wa kubuni, kuonyesha ukurasa huu unavyofanya kazi. Hakuna kinachohifadhiwa.') }}</div>
            <div class="d-flex flex-wrap gap-2"><button class="btn" :class="example ? 'btn-primary' : 'btn-outline-primary'" @click="show(!example)">{{ example ? t('Back to real members', 'Rudi kwa wanachama halisi') : t('See an example', 'Ona mfano') }}</button><button v-if="page.data.members.length" class="btn btn-outline-primary" @click="saving = true">{{ t('Sign or download', 'Saini au pakua') }}</button></div>
            <div class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('First gift of the members', 'Kipawa cha kwanza cha wanachama') }}</h2><p class="small text-secondary">{{ t(`${page.data.members.length} have finished. Tap one to see the people.`, `${page.data.members.length} wamemaliza. Gusa kimoja kuona watu.`) }}</p>
                <button v-for="c in counts" :key="c.key" type="button" class="bar" :class="{ on: gift === c.key }" :aria-pressed="gift === c.key" @click="gift = gift === c.key ? '' : c.key"><span class="d-flex justify-content-between"><span>{{ title(c.key) }}</span><b class="num">{{ c.n }}</b></span><span class="track"><i :style="{ width: (c.n / most) * 100 + '%', background: IN }"></i></span></button></div></div>

            <div class="card"><div class="card-body"><div class="row g-3">
                <div class="col-sm-6"><label class="form-label" for="g-gift">{{ t('Gift', 'Kipawa') }}</label><select id="g-gift" v-model="gift" class="form-select"><option value="">{{ t('All', 'Vyote') }}</option><option v-for="c in counts" :key="c.key" :value="c.key">{{ title(c.key) }}</option></select><div v-if="gift" class="form-check mt-2"><input id="g-second" v-model="second" type="checkbox" class="form-check-input"><label for="g-second" class="form-check-label">{{ t('Include it as second gift', 'Jumuisha kama kipawa cha pili') }}</label></div></div>
                <div class="col-sm-6"><label class="form-label" for="g-heart">{{ t('Heart', 'Moyo na mzigo') }}</label><select id="g-heart" v-model="heart" class="form-select"><option value="">{{ t('All', 'Yote') }}</option><option v-for="(n, k) in page.data.tags.heart" :key="k" :value="k">{{ lang(n) }}</option></select></div>
                <div class="col-sm-6"><label class="form-label" for="g-ability">{{ t('Ability', 'Ujuzi') }}</label><select id="g-ability" v-model="ability" class="form-select"><option value="">{{ t('All', 'Wote') }}</option><option v-for="(n, k) in page.data.tags.abilities" :key="k" :value="k">{{ lang(n) }}</option></select></div>
                <div v-if="page.data.everyone" class="col-sm-6"><label class="form-label" for="g-dept">{{ t('Department', 'Idara') }}</label><select id="g-dept" v-model="dept" class="form-select"><option :value="null">{{ t('All', 'Zote') }}</option><option :value="0">{{ t('No department', 'Bila idara') }}</option><option v-for="d in store.state.departments" :key="d.id" :value="d.id">{{ tr(d) }}</option></select></div>
                <div class="col-12"><label class="form-label" for="g-q">{{ t('Name', 'Jina') }}</label><input id="g-q" v-model="q" type="search" class="form-control"></div></div></div></div>

            <div class="card"><div class="card-body"><div class="d-flex justify-content-between align-items-center gap-2 mb-2"><p class="text-secondary mb-0">{{ rows.length }} {{ t('members', 'wanachama') }}</p><button v-if="filtered" class="btn btn-link p-0" @click="clear">{{ t('Clear filters', 'Ondoa vichujio') }}</button></div>
                <div v-for="m in rows" :key="m.id" class="list-row"><div><b>{{ m.name }}</b><div><span class="badge b-ok">{{ title(m.result.primary) }}</span> <span class="badge b-wait">{{ title(m.result.secondary) }}</span> <span v-if="m.locked" class="badge b-plain">{{ t('Not opened for the member', 'Hajafunguliwa mwanachama') }}</span></div><div class="small text-secondary">{{ tr(department(m.department_id)) || t('No department', 'Bila idara') }} · {{ date(m.result.date) }}</div><div v-if="m.result.heart.length" class="small">{{ m.result.heart.map((k) => tag('heart', k)).join(', ') }}</div></div><button class="btn btn-sm btn-primary" @click="view(m)">{{ t('Open', 'Fungua') }}</button></div>
                <p v-if="!rows.length" class="mb-0">{{ page.data.members.length ? t('Nobody matches.', 'Hakuna anayelingana.') : t('Nobody has finished yet. Ask members to open “My calling” in the menu.', 'Bado hakuna aliyemaliza. Waombe wanachama wafungue "Wito wangu" kwenye menyu.') }}</p></div></div>
            <p v-if="page.data.missing.length" class="mb-0"><b>{{ t('Not yet:', 'Bado:') }}</b> {{ page.data.missing.join(', ') }}</p>
        </template>

        <AppModal v-if="saving" :title="t('Members’ giftings', 'Vipawa vya wanachama')" @close="saving = false"><div class="d-grid gap-4"><SignBox v-if="!example" kind="giftings" query="" /><div class="d-grid gap-2"><FilePreview :href="all" :title="t('Members’ giftings', 'Vipawa vya wanachama')" /><a class="btn btn-outline-primary" :href="all">{{ t('Word document', 'Hati ya Word') }}</a></div></div></AppModal>
        <AppModal v-if="who" :title="who.name" @close="who = null"><div class="d-grid gap-4"><div class="d-flex flex-wrap gap-2"><Reach v-if="who.phone" :phone="who.phone" :name="who.name" /><template v-if="!example"><FilePreview :href="one" :title="`${t('Calling', 'Wito')}: ${who.name}`" /><a class="btn btn-outline-primary" :href="one">{{ t('Report in Word', 'Ripoti ya Word') }}</a></template></div><SignBox v-if="!example" kind="calling" :query="`id=${who.result.id}`" />
            <div v-if="who.locked"><p class="mb-2">{{ t(`This member has not given ${money(page.data.gift)} yet, so they see only their first area.`, `Mwanachama huyu bado hajatoa ${money(page.data.gift)}, hivyo anaona eneo la kwanza tu.`) }}</p><button v-if="can.admin" class="btn btn-sm btn-outline-primary" :disabled="store.busy" @click="openFree">{{ t('Open it without a gift', 'Mfungulie bila sadaka') }}</button></div>
            <form v-if="can.admin && !example" class="d-grid gap-2" @submit.prevent="move"><label class="form-label mb-0" for="g-place">{{ t('Place in a department', 'Mpange kwenye idara') }}</label><div class="d-flex gap-2"><select id="g-place" v-model="place" class="form-select"><option :value="null">{{ t('None', 'Hakuna') }}</option><option v-for="d in store.state.departments" :key="d.id" :value="d.id">{{ tr(d) }}</option></select><button class="btn btn-primary" :disabled="store.busy || place === who.department_id">{{ t('Save', 'Hifadhi') }}</button></div><p v-if="who.position !== 'member' && place !== who.department_id" class="small mb-0">{{ t('This person leads or assists in the current department. Moving makes them an ordinary member of the new one.', 'Mtu huyu ni kiongozi au msaidizi kwenye idara ya sasa. Akihamishwa atakuwa mwanachama wa kawaida kwenye idara mpya.') }}</p></form>
            <CallingResult :result="who.result" :categories="page.data.categories" :tags="page.data.tags" leader /></div></AppModal>
    </div>
</template>

<style scoped>.sample { background: var(--k-gold); color: var(--k-ink); border-radius: .5rem; padding: .85rem 1rem; }
.bar { display: block; width: 100%; padding: .45rem .5rem; border: 2px solid transparent; border-radius: .5rem; background: none; color: inherit; text-align: left; } .bar.on { border-color: var(--t-act); background: var(--c-soft); } .track { display: block; height: 10px; border-radius: 0 4px 4px 0; background: var(--c-track); } .track i { display: block; height: 100%; border-radius: 0 4px 4px 0; }</style>

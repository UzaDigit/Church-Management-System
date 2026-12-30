<script setup>
import { computed, ref } from 'vue';
import { act, ask, department, me, store, useForm, usePage } from '../store';
import { POSITIONS, TEAMS, options, word } from '../labels';
import { t, tr } from '../i18n';
import ChoiceList from '../components/ChoiceList.vue';
import OfficeTitle from '../components/OfficeTitle.vue';
import { lang } from '../growth';
const page = usePage('leadership', { groups: {}, admin_only: null, categories: [] });
const cats = computed(() => page.data.categories);
const items = computed(() => Object.assign({}, ...Object.values(page.data.groups).map((g) => g.items)));
const allowed = (c) => Object.keys(items.value).filter((k) => c.permissions.includes(k)).map((k) => lang(items.value[k]));
const more = ref(null);
// ---- category and its permissions
const open = ref(false); const form = useForm({ id: null, key: null, name_sw: '', name_en: '', permissions: [] });
const edit = (c) => { form.reset({ id: c?.id ?? null, key: c?.key ?? null, name_sw: c?.name_sw ?? '', name_en: c?.name_en ?? '', permissions: [...(c?.permissions ?? [])] }); open.value = true; };
const save = async () => { if (await (form.data.id ? form.send('PUT', `leadership/${form.data.id}`) : form.send('POST', 'leadership'))) { open.value = false; page.reload(); } };
const remove = async (c) => { if (await ask(t(`Remove the category "${tr(c)}"?`, `Uondoe nafasi ya "${tr(c)}"?`)) && await act('DELETE', `leadership/${c.id}`)) page.reload(); };
const ideas = [['Operator wa ofisi', 'Office operator', ['attendance']], ['Katibu', 'Secretary', ['members', 'announce', 'activities_all', 'report']], ['Mchungaji / Mlezi', 'Pastor / Carer', ['care', 'prayer', 'testimonies', 'giftings_all']], ['Mratibu wa programu', 'Programme coordinator', ['department', 'activities_all', 'library']], ['Mwidhinishaji wa fedha', 'Finance approver', ['finance_see', 'expenses_approve']], ['Mkaguzi', 'Auditor', ['finance_see']]];
const left = computed(() => ideas.filter(([sw]) => !cats.value.some((c) => c.name_sw === sw)));
const idea = ([sw, en, may]) => { Object.assign(form.data, { name_sw: sw, name_en: en, permissions: [...may] }); };
const both = computed(() => form.data.permissions.includes('finance_handle') && form.data.permissions.includes('expenses_approve'));
const calling = ref(null); const names = useForm({ name_sw: '', name_en: '' });
const rename = (c) => { names.reset({ name_sw: c.name_sw, name_en: c.name_en }); calling.value = c; };
const saveName = async () => { if (await names.send('PUT', `leadership/${calling.value.id}/name`)) { calling.value = null; page.reload(); } };
// ---- people
const titling = ref(null); const naming = ref(false); const who = useForm({ member: null, leadership_id: null, department_id: null, position: 'leader', team: 'leadership' });
const members = computed(() => store.state.members.filter((u) => u.status === 'active'));
const appoint = (c, u) => { who.reset({ member: u?.id ?? null, leadership_id: c?.id ?? null, department_id: u?.department_id ?? null, position: u?.position ?? (c?.key === 'leader' ? 'leader' : 'member'), team: u?.team ?? 'leadership' }); naming.value = true; };
const pick = (id) => { const u = members.value.find((x) => x.id === id); if (u) { who.data.department_id = u.department_id; if (u.position !== 'member') who.data.position = u.position; } };
const chosen = computed(() => cats.value.find((c) => c.id === who.data.leadership_id));
const send = async () => { if (await who.send('PUT', `members/${who.data.member}/leadership`)) { naming.value = false; page.reload(); } };
const end = async (u) => { if (await ask(t(`End the leadership of ${u.name}? They stay a member.`, `Umwondolee ${u.name} uongozi? Atabaki kuwa mwanachama.`)) && await act('PUT', `members/${u.id}/leadership`, { leadership_id: null, department_id: u.department_id, position: 'member' })) page.reload(); };
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Leadership and permissions', 'Uongozi na ruhusa') }}</h1><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="!page.ready" @click="appoint()">{{ t('Appoint a leader', 'Teua kiongozi') }}</button><button class="btn btn-outline-primary" :disabled="!page.ready" @click="edit()">{{ t('Add a category', 'Ongeza nafasi') }}</button></div></div>
        <p class="mb-0">{{ t('A category here is a role in the system: what a person may do. The title at KDTC, such as Executive Director, is written with the button “KDTC title” and is used on signatures.', 'Nafasi hapa ni ya kwenye mfumo: mtu anaruhusiwa kufanya nini. Cheo cha KDTC, kama Mkurugenzi Mtendaji, kinaandikwa kwa kitufe cha “Cheo KDTC” na ndicho kinachotumika kwenye saini.') }}</p>
        <ChoiceList v-if="page.data.offices" class="titles" :list="page.data.offices" @saved="page.reload()" />
        <p class="mb-0">{{ t('Create the leadership categories KDTC has, choose what each may do in this system, then appoint people. A change applies at once to everyone in that category.', 'Tengeneza nafasi za uongozi zilizopo KDTC, chagua kila nafasi iruhusiwe nini kwenye mfumo, kisha teua watu. Mabadiliko yanaanza mara moja kwa wote wenye nafasi hiyo.') }}</p>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>

        <div class="row g-4"><div v-for="c in cats" :key="c.id" class="col-xl-6"><div class="card h-100"><div class="card-body">
            <div class="d-flex justify-content-between gap-2"><h2 class="card-title mb-0">{{ tr(c) }}</h2></div><div class="d-flex flex-wrap gap-2 mt-2"><button class="btn btn-sm btn-outline-primary" :aria-label="t('Change the name: ', 'Badili jina: ') + tr(c)" @click="rename(c)">{{ t('Change name', 'Badili jina') }}</button><button v-if="c.key !== 'admin'" class="btn btn-sm btn-outline-primary" @click="edit(c)">{{ t('Permissions', 'Ruhusa') }}</button></div>
            <p v-if="c.key === 'admin'" class="mb-2 mt-2">{{ t('May do everything in the system. Choose very few people.', 'Anaweza kufanya kila kitu kwenye mfumo. Chagua watu wachache sana.') }}</p>
            <template v-else><ul v-if="allowed(c).length" class="mb-1 mt-2"><li v-for="x in more === c.id ? allowed(c) : allowed(c).slice(0, 3)" :key="x">{{ x }}</li></ul><p v-else class="text-secondary mb-1 mt-2">{{ t('No permission chosen yet.', 'Bado hakuna ruhusa iliyochaguliwa.') }}</p><button v-if="allowed(c).length > 3" class="btn btn-link p-0" @click="more = more === c.id ? null : c.id">{{ more === c.id ? t('Show less', 'Onyesha chache') : t(`Show all ${allowed(c).length}`, `Onyesha zote ${allowed(c).length}`) }}</button></template>
            <h3 class="h6 mt-3 mb-1">{{ t('People', 'Watu') }} ({{ c.people.length }})</h3>
            <div v-for="u in c.people" :key="u.id" class="list-row py-2"><div><b>{{ u.name }}</b><div v-if="u.office_key">{{ word('offices', u.office_key) }}</div><div class="small text-secondary">{{ [tr(department(u.department_id)), u.position !== 'member' && u.department_id && POSITIONS[u.position](), u.status === 'suspended' && t('suspended', 'amesimamishwa'), u.status === 'inactive' && t('deactivated', 'akaunti imezimwa')].filter(Boolean).join(' · ') || t('No department', 'Bila idara') }}</div></div><div v-if="u.status === 'active'" class="d-flex flex-wrap gap-2"><button class="btn btn-sm btn-outline-primary" @click="titling = u">{{ t('KDTC title', 'Cheo KDTC') }}</button><template v-if="u.id !== me.id"><button class="btn btn-sm btn-outline-primary" @click="appoint(c, u)">{{ t('Change', 'Badili') }}</button><button class="btn btn-sm btn-outline-danger" @click="end(u)">{{ t('End', 'Ondoa') }}</button></template></div></div>
            <p v-if="!c.people.length" class="text-secondary mb-2">{{ t('Nobody yet.', 'Bado hakuna mtu.') }}</p>
            <div class="d-flex flex-wrap gap-2 mt-2"><button class="btn btn-sm btn-primary" @click="appoint(c)">{{ t('Appoint', 'Teua') }}</button><button v-if="!c.key && !c.people.length" class="btn btn-sm btn-outline-danger" @click="remove(c)">{{ t('Remove category', 'Ondoa nafasi') }}</button></div>
        </div></div></div></div>
        <p v-if="page.ready" class="small text-secondary mb-0">{{ lang(page.data.admin_only) }}</p>

        <AppModal v-if="open" :title="form.data.id ? t('Category and permissions', 'Nafasi na ruhusa') : t('Add a category', 'Ongeza nafasi')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="save">
            <div v-if="!form.data.id && left.length"><div class="small mb-1">{{ t('Start from an example, then change it:', 'Anza na mfano, kisha ubadilishe:') }}</div><div class="d-flex flex-wrap gap-2"><button v-for="x in left" :key="x[0]" type="button" class="btn btn-sm btn-outline-primary" @click="idea(x)">{{ t(x[1], x[0]) }}</button></div></div>
            <FormField name="name_sw" :form="form" :label="t('Name in Swahili', 'Jina kwa Kiswahili')" maxlength="80" required /><FormField name="name_en" :form="form" :label="t('Name in English', 'Jina kwa Kiingereza')" maxlength="80" />
            <fieldset v-for="(g, k) in page.data.groups" :key="k"><legend class="h5 mb-1">{{ lang(g) }}</legend><div v-for="(x, p) in g.items" :key="p" class="form-check py-1"><input :id="'may-' + p" v-model="form.data.permissions" type="checkbox" class="form-check-input" :value="p"><label :for="'may-' + p" class="form-check-label">{{ lang(x) }} <span v-if="x.money" class="badge b-wait">{{ t('money', 'fedha') }}</span></label></div></fieldset>
            <p v-if="both" class="note mb-0">{{ t('This category can both approve a request and pay it. It is safer to give these to two different people.', 'Nafasi hii inaweza kuidhinisha na pia kulipa. Ni salama zaidi kuwapa watu wawili tofauti.') }}</p>
            <p v-if="form.data.permissions.includes('finance_handle')" class="note mb-0">{{ t('While someone holds this, administrators see the money but no longer confirm contributions or pay.', 'Mtu akiwa na nafasi hii, msimamizi mkuu anaona fedha lakini hathibitishi michango wala kulipa tena.') }}</p>
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>

        <AppModal v-if="calling" :title="t('Change name', 'Badili jina')" @close="calling = null"><form class="d-grid gap-3" @submit.prevent="saveName"><p class="mb-0">{{ t('Only the name changes. The people and their permissions stay the same.', 'Jina pekee linabadilika. Watu na ruhusa zao vinabaki vilevile.') }}</p><FormField name="name_sw" :form="names" :label="t('Name in Swahili', 'Jina kwa Kiswahili')" maxlength="80" required /><FormField name="name_en" :form="names" :label="t('Name in English', 'Jina kwa Kiingereza')" maxlength="80" /><p v-if="names.problem" class="text-danger mb-0">{{ names.problem }}</p><button class="btn btn-primary" :disabled="names.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
        <OfficeTitle v-if="titling" :person="titling" @close="titling = null" @saved="page.reload()" />
        <AppModal v-if="naming" :title="t('Appoint a leader', 'Teua kiongozi')" @close="naming = false"><form class="d-grid gap-3" @submit.prevent="send">
            <FormField name="member" :form="who" :label="t('Member', 'Mwanachama')" :options="members.filter((u) => u.id !== me.id).map((u) => ({ value: u.id, label: u.name }))" required @change="pick(who.data.member)" />
            <FormField name="leadership_id" :form="who" :label="t('Category', 'Nafasi')" :options="cats.map((c) => ({ value: c.id, label: tr(c) }))" required />
            <p v-if="chosen?.key === 'admin'" class="note mb-0">{{ t('This person will be able to do everything, including removing you.', 'Mtu huyu ataweza kufanya kila kitu, pamoja na kukuondoa wewe.') }}</p>
            <FormField name="team" :form="who" :label="t('On the public page, under', 'Kwenye ukurasa wa umma, chini ya')" :options="options(TEAMS)" :hint="t('Appears after the person agrees on their profile page.', 'Ataonekana akishakubali kwenye Wasifu wangu.')" required />
            <FormField name="department_id" :form="who" :label="t('Department', 'Idara')" :empty="t('None', 'Hakuna')" :options="store.state.departments.map((x) => ({ value: x.id, label: tr(x) }))" /><FormField v-if="who.data.department_id" name="position" :form="who" :label="t('Place in department', 'Nafasi kwenye idara')" :options="options(POSITIONS)" />
            <p v-if="!who.data.department_id && chosen?.permissions.some((p) => ['department', 'activities', 'giftings'].includes(p))" class="note mb-0">{{ t('This category works with its own department. Choose one, or those permissions will not open anything.', 'Nafasi hii inafanya kazi na idara yake. Chagua idara, la sivyo ruhusa hizo hazitafungua kitu.') }}</p>
            <p v-if="who.problem" class="text-danger mb-0">{{ who.problem }}</p><button class="btn btn-primary" :disabled="who.sending || !who.data.member || !who.data.leadership_id">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
    </div>
</template>

<style scoped>.titles { height: auto !important; } .note { background: var(--c-note); border-radius: .5rem; padding: .75rem 1rem; } ul { padding-left: 1.2rem; }</style>

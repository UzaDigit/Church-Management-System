<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { act, ask, say, useForm, usePage } from '../store';
import { cut } from '../picture';
import { t, tr } from '../i18n';
import AppModal from './AppModal.vue';
/** The people shown under "Our leaders" on the public page. */
const page = usePage('settings/leaders', { leaders: [] });
const blank = { id: null, name: '', role_sw: '', role_en: '', bio_sw: '', bio_en: '', shown: true, image: null, no_photo: false };
const form = useForm(blank); const open = ref(false); const now = ref(null); const busy = ref(false);
const seen = computed(() => form.data.image ?? (form.data.no_photo ? null : now.value));
const edit = (l) => { form.reset(l ? { ...blank, id: l.id, name: l.name, role_sw: l.role_sw, role_en: l.role_en, bio_sw: l.bio_sw ?? '', bio_en: l.bio_en ?? '', shown: l.shown } : { ...blank }); now.value = l?.photo ?? null; open.value = true; };
// The button on the public page opens the form at once.
const route = useRoute(); const router = useRouter();
onMounted(() => { if (route.query.leader === 'new') { edit(); router.replace({ query: {} }); } });
const choose = async (e) => { const file = e.target.files[0]; e.target.value = ''; if (!file) return; busy.value = true; try { form.data.image = await cut(file, 600, 750); form.data.no_photo = false; } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); } finally { busy.value = false; } };
const save = async () => { if (await (form.data.id ? form.send('PUT', `settings/leaders/${form.data.id}`) : form.send('POST', 'settings/leaders'))) { open.value = false; page.reload(); } };
const run = async (...x) => { await act(...x); page.reload(); };
const remove = async (l) => { if (await ask(t(`Remove ${l.name} from the leaders?`, `Umwondoe ${l.name} kwenye viongozi?`))) run('DELETE', `settings/leaders/${l.id}`); };
</script>

<template>
    <div class="card"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-2 mb-2"><div><h2 class="card-title mb-1">{{ t('Our leaders', 'Viongozi wetu') }}</h2><div class="small text-secondary">{{ t('Shown on the public page with a photo, role and short biography. It does not give anyone rights in the system.', 'Wanaonekana kwenye ukurasa wa umma wakiwa na picha, nafasi na maelezo mafupi. Hakumpi mtu ruhusa yoyote kwenye mfumo.') }}</div></div><button class="btn btn-sm btn-primary align-self-start" @click="edit()">{{ t('Add a leader', 'Ongeza kiongozi') }}</button></div>
        <p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p><p v-else-if="page.ready && !page.data.leaders.length" class="text-secondary mb-0">{{ t('No leaders yet, so this part is not on the public page.', 'Bado hakuna kiongozi, kwa hiyo sehemu hii haionekani kwa umma.') }}</p>
        <div v-for="(l, i) in page.data.leaders" :key="l.id" class="list-row"><Avatar :src="l.photo" :name="l.name" :size="56" /><div class="flex-fill" style="flex-basis: 180px"><b>{{ l.name }}</b><div class="small text-secondary">{{ tr(l, 'role') }}</div></div><div class="d-flex flex-wrap align-items-center gap-2"><span v-if="!l.shown" class="badge b-plain">{{ t('Hidden', 'Amefichwa') }}</span><button v-if="i" class="btn btn-sm btn-outline-primary" @click="run('POST', `settings/leaders/${l.id}/up`)">{{ t('Move up', 'Pandisha') }}</button><button class="btn btn-sm btn-outline-primary" @click="edit(l)">{{ t('Edit', 'Hariri') }}</button><button class="btn btn-sm btn-outline-danger" @click="remove(l)">{{ t('Remove', 'Ondoa') }}</button></div></div>
        <AppModal v-if="open" :title="form.data.id ? t('Edit leader', 'Hariri kiongozi') : t('Add a leader', 'Ongeza kiongozi')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="save">
            <div class="d-flex align-items-center gap-3"><img v-if="seen" :src="seen" alt="" width="88" height="110" class="rounded" style="object-fit: cover"><div class="d-grid gap-2"><div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary" :class="{ disabled: busy }">{{ seen ? t('Change photo', 'Badili picha') : t('Add photo', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="seen" type="button" class="btn btn-sm btn-outline-danger" @click="form.data.image = null; form.data.no_photo = true">{{ t('Remove', 'Ondoa') }}</button></div><span class="small text-secondary">{{ t('Best: an upright photo, 1200 × 1500, face near the top.', 'Bora: picha ya wima, 1200 × 1500, uso ukiwa juu.') }}</span></div></div><p v-if="form.errors.image" class="text-danger small mb-0">{{ form.errors.image }}</p>
            <FormField name="name" :form="form" :label="t('Full name, with title', 'Jina kamili, pamoja na cheo')" maxlength="120" required />
            <div class="row g-3"><div class="col-sm-6"><FormField name="role_sw" :form="form" :label="t('Role, in Swahili', 'Nafasi, kwa Kiswahili')" maxlength="120" required /></div><div class="col-sm-6"><FormField name="role_en" :form="form" :label="t('Role, in English', 'Nafasi, kwa Kiingereza')" maxlength="120" /></div></div>
            <FormField name="bio_sw" type="textarea" :form="form" :label="t('Short biography, in Swahili', 'Maelezo mafupi, kwa Kiswahili')" :hint="t('Two or three sentences are enough.', 'Sentensi mbili au tatu zinatosha.')" maxlength="900" /><FormField name="bio_en" type="textarea" :form="form" :label="t('Short biography, in English', 'Maelezo mafupi, kwa Kiingereza')" :hint="t('Empty: the Swahili words are used.', 'Ukiacha wazi: yatatumika maneno ya Kiswahili.')" maxlength="900" />
            <FormField name="shown" type="checkbox" :form="form" :label="t('Show on the public page. The leader has agreed to this.', 'Aonekane kwenye ukurasa wa umma. Kiongozi mwenyewe amekubali.')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending || busy">{{ t('Save', 'Hifadhi') }}</button></form></AppModal></div></div>
</template>

<script setup>
import { ref } from 'vue';
import { say, useForm } from '../../store';
import { crop } from '../../picture';
import { choices } from '../../labels';
import { t } from '../../i18n';
/** A new group, or changes to one. An administrator sets everything; a group leader what the group's page shows. */
const props = defineProps({ group: Object, all: Boolean }); const emit = defineEmits(['close', 'saved']);
const g = props.group; const form = useForm({ name: g?.name ?? '', description: g?.description ?? '', purpose: g?.purpose ?? null, is_announcement_only: g?.is_announcement_only ?? false, may_ask: g?.may_ask ?? false, shows_history: g?.shows_history ?? false, image: null, no_image: false });
const shown = ref(g?.picture ?? null);
const pick = async (e) => { const f = e.target.files[0]; e.target.value = ''; if (!f) return; try { const p = await crop(f, 256, 256, true); if (p) { form.data.image = shown.value = p; form.data.no_image = false; } } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); } };
const save = async () => { const r = await form.send(g ? 'PUT' : 'POST', g ? `chat/${g.id}` : 'chat/groups'); if (r) emit('saved', r.id); };
</script>

<template>
    <AppModal :title="g ? t('Change the group', 'Badili kikundi') : t('New group', 'Kikundi kipya')" @close="$emit('close')"><form class="d-grid gap-3" @submit.prevent="save">
        <div class="d-flex align-items-center gap-3"><Avatar :src="shown" :name="form.data.name || '?'" :size="72" /><div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary">{{ shown ? t('Change the picture', 'Badili picha') : t('Add a picture', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="pick"></label><button v-if="shown" type="button" class="btn btn-sm btn-outline-danger" @click="shown = null; form.data.image = null; form.data.no_image = true">{{ t('Remove', 'Ondoa') }}</button></div></div><p v-if="form.errors.image" class="text-danger mb-0">{{ form.errors.image }}</p>
        <template v-if="all"><FormField name="name" :form="form" :label="t('Name', 'Jina')" maxlength="100" required /><FormField name="purpose" :form="form" :label="t('Kind of group', 'Aina ya kikundi')" :options="choices('groups', g?.purpose)" empty="" required /></template>
        <FormField name="description" type="textarea" :form="form" :label="t('What it is for', 'Ni cha nini')" maxlength="600" />
        <FormField name="is_announcement_only" type="checkbox" :form="form" :label="t('Only leaders write here', 'Viongozi pekee ndio wanaoandika hapa')" />
        <FormField name="may_ask" type="checkbox" :form="form" :label="t('Members see this group and may ask to join', 'Wanachama wanaona kikundi hiki na wanaweza kuomba kujiunga')" />
        <FormField v-if="all" name="shows_history" type="checkbox" :form="form" :label="t('New people see what was written before they came', 'Wapya wanaona yaliyoandikwa kabla hawajaingia')" />
        <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ g ? t('Save', 'Hifadhi') : t('Create the group', 'Anzisha kikundi') }}</button></form></AppModal>
</template>

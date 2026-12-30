<script setup>
import { useForm } from '../store';
import { t } from '../i18n';
/** The administrator writes a person's title at KDTC. It changes nothing in what they may do. */
const props = defineProps({ person: Object }); const emit = defineEmits(['close', 'saved']);
const form = useForm({ office_sw: props.person.office_sw ?? '', office_en: props.person.office_en ?? '' });
const IDEAS = [['Mkurugenzi Mtendaji', 'Executive Director'], ['Katibu Mkuu', 'General Secretary'], ['Mhazini', 'Treasurer'], ['Mwenyekiti', 'Chairperson'], ['Mshauri', 'Advisor'], ['Mratibu wa programu', 'Programme Coordinator']];
const save = async () => { for (const k in form.data) form.data[k] = form.data[k]?.trim() || null; if (await form.send('PUT', `members/${props.person.id}/office`)) { emit('saved'); emit('close'); } };
</script>

<template>
    <AppModal :title="t('Title at KDTC', 'Cheo KDTC')" @close="$emit('close')"><form class="d-grid gap-3" @submit.prevent="save"><p class="mb-0"><b>{{ person.name }}</b><br>{{ t('This title is shown on signatures, in the chat and beside the name. It does not change what the person may do in the system.', 'Cheo hiki kinaonekana kwenye saini, mazungumzo na pembeni ya jina. Hakibadilishi anachoruhusiwa kufanya kwenye mfumo.') }}</p>
        <div class="d-flex flex-wrap gap-2"><button v-for="[sw, en] in IDEAS" :key="en" type="button" class="btn btn-sm btn-outline-primary" @click="form.data.office_sw = sw; form.data.office_en = en">{{ t(en, sw) }}</button></div>
        <FormField name="office_sw" :form="form" :label="t('Title in Swahili', 'Cheo kwa Kiswahili')" maxlength="120" /><FormField name="office_en" :form="form" :label="t('Title in English', 'Cheo kwa Kiingereza')" maxlength="120" :hint="t('Leave both empty to remove the title.', 'Acha zote wazi kuondoa cheo.')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
</template>

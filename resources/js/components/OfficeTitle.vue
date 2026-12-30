<script setup>
import { useForm } from '../store';
import { choices } from '../labels';
import { t } from '../i18n';
/** The administrator chooses a person's title at KDTC, from the list "KDTC titles". It changes nothing in what they may do. */
const props = defineProps({ person: Object }); const emit = defineEmits(['close', 'saved']);
const form = useForm({ office_key: props.person.office_key ?? null });
const save = async () => { if (await form.send('PUT', `members/${props.person.id}/office`)) { emit('saved'); emit('close'); } };
</script>

<template>
    <AppModal :title="t('Title at KDTC', 'Cheo KDTC')" @close="$emit('close')"><form class="d-grid gap-3" @submit.prevent="save"><p class="mb-0"><b>{{ person.name }}</b><br>{{ t('This title is shown on signatures, in the chat and beside the name. It does not change what the person may do in the system.', 'Cheo hiki kinaonekana kwenye saini, mazungumzo na pembeni ya jina. Hakibadilishi anachoruhusiwa kufanya kwenye mfumo.') }}</p>
        <FormField name="office_key" :form="form" :label="t('Title', 'Cheo')" :empty="t('No title', 'Hana cheo')" :options="choices('offices', person.office_key)" :hint="t('Is it missing? Add it at “KDTC titles” in Leadership and permissions.', 'Hakipo? Kiongeze kwenye “Vyeo vya KDTC” ndani ya Uongozi na ruhusa.')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
</template>

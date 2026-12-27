<script setup>
import { useForm } from '../store';
import { t } from '../i18n';
import SeriesFields from './SeriesFields.vue';
/** Changes the title, the words, or the series of something already in the library. */
const props = defineProps({ item: Object, series: Array, items: Array });
const emit = defineEmits(['close', 'saved']);
const form = useForm({ title: props.item.title, description: props.item.description, series_id: props.item.series_id, series_title: null, part: props.item.part });
const save = async () => { if (await form.send('PUT', `library/${props.item.id}`)) emit('saved'); };
</script>

<template><AppModal :title="t('Edit', 'Hariri')" @close="$emit('close')"><form class="d-grid gap-3" @submit.prevent="save"><SeriesFields :form="form" :series="series" :items="items" :editing="item" /><FormField name="title" :form="form" :label="t('Title', 'Kichwa')" maxlength="160" required /><FormField name="description" type="textarea" :form="form" :label="t('Description', 'Maelezo')" maxlength="600" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal></template>

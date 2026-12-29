<script setup>
import { useForm, store } from '../../store';
import { t, today, tr } from '../../i18n';
/** A new album, or the words of one. From an event of the calendar, its name and day are already filled in. */
const props = defineProps({ album: Object, event: Object });
const emit = defineEmits(['close', 'saved']);
const from = props.album ?? props.event ?? {};
const form = useForm({ title_sw: from.title_sw ?? '', title_en: from.title_en ?? '', about_sw: from.about_sw ?? '', about_en: from.about_en ?? '', held_on: props.album?.held_on ?? props.event?.starts_on ?? today(), ...(props.album ? {} : { activity_id: props.event?.id ?? null, department_id: store.state.me?.department_id ?? null }) });
const save = async () => { const done = await form.send(props.album ? 'PUT' : 'POST', props.album ? `gallery/${props.album.id}` : 'gallery'); if (done) emit('saved', done.id); };
</script>

<template>
    <AppModal :title="album ? t('Change the words', 'Badili maneno') : event ? tr(event, 'title') : t('New album', 'Albamu mpya')" @close="emit('close')"><form class="d-grid gap-3" @submit.prevent="save">
        <FormField name="title_sw" :form="form" :label="t('Name of the event, in Swahili', 'Jina la tukio, kwa Kiswahili')" maxlength="160" /><FormField name="title_en" :form="form" :label="t('In English (if you like)', 'Kwa Kiingereza (ukipenda)')" maxlength="160" />
        <FormField name="held_on" type="date" :form="form" :label="t('Day it was held', 'Siku lilipofanyika')" :max="today()" required />
        <FormField name="about_sw" type="textarea" :form="form" :label="t('What happened, in Swahili (if you like)', 'Kilichofanyika, kwa Kiswahili (ukipenda)')" maxlength="2000" /><FormField name="about_en" type="textarea" :form="form" :label="t('In English (if you like)', 'Kwa Kiingereza (ukipenda)')" maxlength="2000" />
        <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><p v-if="form.errors.activity_id" class="text-danger mb-0">{{ form.errors.activity_id }}</p><button class="btn btn-primary" :disabled="form.sending">{{ album ? t('Save', 'Hifadhi') : t('Continue and add pictures', 'Endelea uweke picha') }}</button></form></AppModal>
</template>

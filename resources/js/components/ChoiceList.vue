<script setup>
import { computed, ref } from 'vue';
import { useForm } from '../store';
import { t } from '../i18n';
/** One list people choose from: add, rename in both languages, move, switch off, and remove what was never used. */
const props = defineProps({ list: Object });
const emit = defineEmits(['saved']);
const open = ref(false); const form = useForm({ items: [] });
const start = () => { form.reset({ items: props.list.items.map((i) => ({ ...i })) }); open.value = true; };
const add = () => { form.data.items.push({ key: null, sw: '', en: '', off: false, id: Date.now() }); setTimeout(() => document.querySelector('.choice:last-of-type input')?.focus()); };
const up = (i) => { const a = form.data.items; [a[i - 1], a[i]] = [a[i], a[i - 1]]; form.errors = {}; };
const drop = (i) => { form.data.items.splice(i, 1); form.errors = {}; };
const save = async () => { const keep = form.data.items; form.data.items = keep.map(({ key, sw, en, off }) => ({ key, sw, en, off })); if (await form.send('PUT', `settings/choices/${props.list.key}`)) { open.value = false; emit('saved'); } else form.data.items = keep; };
const wrong = (i) => form.errors[`items.${i}.sw`] ?? form.errors[`items.${i}.en`];
const on = computed(() => props.list.items.filter((i) => !i.off)); const off = computed(() => props.list.items.length - on.value.length);
</script>

<template>
    <div class="card h-100"><div class="card-body"><div class="d-flex justify-content-between align-items-start gap-2 mb-2"><h2 class="card-title mb-0">{{ t(list.en, list.sw) }}</h2><button class="btn btn-sm btn-primary" :aria-label="t('Change: ', 'Badili: ') + t(list.en, list.sw)" @click="start">{{ t('Change', 'Badili') }}</button></div>
        <div class="d-flex flex-wrap gap-2"><span v-for="i in on" :key="i.key" class="badge b-plain">{{ t(i.en, i.sw) }}</span></div><p v-if="off" class="small text-secondary mb-0 mt-2">{{ t(`${off} switched off`, `${off} imezimwa`) }}</p>
        <AppModal v-if="open" wide :title="t(list.en, list.sw)" @close="open = false"><form class="d-grid gap-3" @submit.prevent="save">
            <p class="small text-secondary mb-0">{{ t('What is switched off can no longer be chosen, but older records keep it.', 'Kilichozimwa hakichaguliwi tena, lakini rekodi za zamani zinabaki nacho.') }}</p>
            <div v-for="(x, i) in form.data.items" :key="x.key ?? x.id" class="choice"><div class="names"><div><label class="form-label small mb-1" :for="`c${i}s`">{{ t('Swahili', 'Kiswahili') }}</label><input :id="`c${i}s`" v-model="x.sw" class="form-control" :class="{ 'is-invalid': wrong(i) }" maxlength="90" required></div><div><label class="form-label small mb-1" :for="`c${i}e`">{{ t('English', 'Kiingereza') }}</label><input :id="`c${i}e`" v-model="x.en" class="form-control" maxlength="90"></div></div>
                <div class="d-flex flex-wrap align-items-center gap-2"><div class="form-check form-switch mb-0 me-auto"><input :id="`c${i}o`" type="checkbox" role="switch" class="form-check-input" :checked="!x.off" :disabled="x.fixed" @change="x.off = !$event.target.checked"><label :for="`c${i}o`" class="form-check-label ms-2">{{ x.fixed ? t('Always on: the system uses it', 'Inabaki: mfumo unaitumia') : t('Can be chosen', 'Inaweza kuchaguliwa') }}</label></div><button v-if="i" type="button" class="btn btn-sm btn-outline-primary" @click="up(i)">{{ t('Move up', 'Pandisha') }}</button><button v-if="!x.stays" type="button" class="btn btn-sm btn-outline-danger" @click="drop(i)">{{ t('Remove', 'Ondoa') }}</button></div><p v-if="wrong(i)" class="text-danger small mb-0">{{ wrong(i) }}</p></div>
            <div><button type="button" class="btn btn-outline-primary" @click="add">{{ t('Add one', 'Ongeza') }}</button></div><p v-if="form.errors.items || form.problem" class="text-danger mb-0">{{ form.errors.items ?? form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save the list', 'Hifadhi orodha') }}</button></form></AppModal></div></div>
</template>

<style scoped>.choice { display: grid; gap: .6rem; padding-bottom: 1rem; border-bottom: 1px solid var(--bs-border-color); } .names { display: grid; gap: .6rem; } @media (min-width: 576px) { .names { grid-template-columns: 1fr 1fr; } }</style>

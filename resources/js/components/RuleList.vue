<script setup>
import { watch } from 'vue';
import { ask, useForm } from '../store';
import { t } from '../i18n';
/** Numbers KDTC works by, for one part of System setup. */
const props = defineProps({ rules: Array, title: String });
const emit = defineEmits(['saved']);
const form = useForm({}); const fresh = () => form.reset(Object.fromEntries(props.rules.map((r) => [r.key, r.value])));
watch(() => props.rules, fresh, { immediate: true });
const save = async () => {
    const weeks = props.rules.find((r) => r.key === 'graduate_weeks');
    if (weeks && form.data.graduate_weeks < weeks.value && !await ask(t('Fewer weeks: members who already have enough in a class graduate now; those of the Purpose Discovery Journey get a certificate. Go on?', 'Wiki zinapungua: waliofikisha idadi hiyo kwenye darasa watahitimu sasa; wa Safari ya Kugundua Kusudi watapata na cheti. Uendelee?'))) return;
    const flat = form.data; form.data = { rules: flat }; const done = await form.send('PUT', 'settings/rules'); form.data = flat;
    if (done) emit('saved'); else form.errors = Object.fromEntries(Object.entries(form.errors).map(([k, v]) => [k.replace('rules.', ''), v]));
};
</script>

<template>
    <form class="card h-100" @submit.prevent="save"><div class="card-body d-grid gap-3 align-content-start"><h2 class="card-title mb-0">{{ title }}</h2>
        <div class="rules"><FormField v-for="r in rules" :key="r.key" :name="r.key" type="number" :min="r.min" :max="r.max" :step="r.step" inputmode="decimal" :form="form" :label="t(r.en, r.sw)" :hint="t(`${r.min} to ${r.max}. It began at ${r.start}.`, `${r.min} hadi ${r.max}. Ilianza ${r.start}.`)" required /></div>
        <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><div><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></div></div></form>
</template>

<style scoped>.rules { display: grid; gap: 1rem 1.5rem; align-items: end; } @media (min-width: 768px) { .rules { grid-template-columns: 1fr 1fr; } } @media (min-width: 1200px) { .rules { grid-template-columns: repeat(3, 1fr); } }</style>

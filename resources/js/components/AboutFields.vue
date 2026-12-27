<script setup>
import { computed, ref } from 'vue';
import { store } from '../store';
import { t } from '../i18n';
/** The questions of config/about.php. The needed ones are open; the others wait behind a button. */
const props = defineProps({ form: Object, optional: Boolean, open: Boolean });
const all = computed(() => Object.entries(store.state.public.about).filter(([, q]) => !q.off).map(([key, q]) => ({ key, ...q, choices: q.options && Object.entries(q.options).filter(([v]) => !q.hide?.includes(v) || [props.form.data[key]].flat().includes(v)).map(([value, [sw, en]]) => ({ value, label: t(en, sw) })) })));
const first = computed(() => all.value.filter((q) => q.need && !q.many)); const young = computed(() => props.form.data.age_group === 'u18');
const rest = computed(() => all.value.filter((q) => (!q.need || q.many) && !q.apart && !(young.value && q.key.startsWith('contact_')))); const guardian = computed(() => all.value.filter((q) => q.key.startsWith('contact_')));
const more = ref(props.open);
const flip = (k, v) => { const now = props.form.data[k] ?? []; props.form.data[k] = now.includes(v) ? now.filter((x) => x !== v) : [...now, v]; };
const wrong = computed(() => rest.value.some((q) => props.form.errors[q.key]));
</script>

<template>
    <div class="d-grid gap-3"><div class="row g-3"><div v-for="q in first" :key="q.key" class="col-sm-6"><FormField :name="q.key" :form="form" :label="t(q.en, q.sw)" :type="q.number ? 'number' : 'text'" :empty="q.choices ? t('Choose', 'Chagua') : undefined" :options="q.choices" :maxlength="q.max" :min="q.number ? 0 : undefined" :required="!optional" /></div>
        <template v-if="young"><div class="col-12"><p class="small mb-0">{{ t('For someone under 18, we need a parent or guardian who allows them to join.', 'Kwa aliye chini ya miaka 18, tunahitaji mzazi au mlezi anayemruhusu kujiunga.') }}</p></div><div v-for="q in guardian" :key="q.key" class="col-sm-6"><FormField :name="q.key" :type="q.phone ? 'tel' : 'text'" :form="form" :label="q.phone ? t('Parent or guardian’s phone', 'Simu ya mzazi au mlezi') : t('Parent or guardian’s name', 'Jina la mzazi au mlezi')" required /></div></template></div>
        <button v-if="!more && !wrong" type="button" class="btn btn-outline-primary" @click="more = true">{{ t('Tell us more (optional)', 'Tuambie zaidi (si lazima)') }}</button>
        <div v-else class="row g-3"><div v-for="q in rest" :key="q.key" :class="q.many ? 'col-12' : 'col-sm-6'">
            <fieldset v-if="q.many"><legend class="form-label fs-6">{{ t(q.en, q.sw) }}</legend><div class="d-flex flex-wrap gap-2"><button v-for="o in q.choices" :key="o.value" type="button" class="pick" :class="{ on: form.data[q.key]?.includes(o.value) }" :aria-pressed="!!form.data[q.key]?.includes(o.value)" @click="flip(q.key, o.value)">{{ form.data[q.key]?.includes(o.value) ? '✓ ' : '' }}{{ o.label }}</button></div></fieldset>
            <FormField v-else :name="q.key" :form="form" :label="t(q.en, q.sw)" :type="q.phone ? 'tel' : q.number ? 'number' : 'text'" :empty="q.choices ? t('Not answered', 'Sijajibu') : undefined" :options="q.choices" :maxlength="q.max" :min="q.number ? 0 : undefined" /></div></div></div>
</template>

<style scoped>.pick { min-height: 42px; padding: .3rem .9rem; border: 1px solid #1F6B61; border-radius: 21px; background: none; color: #1F6B61; font-weight: 700; } .pick.on { background: #1F6B61; color: #fff; }</style>

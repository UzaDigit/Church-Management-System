<script setup>
import { computed, ref } from 'vue';
import { store } from '../store';
import { t } from '../i18n';
/** The questions about a member (config/about.php and the administrator's changes). Needed ones are open; optional ones, if any, wait behind a button. */
const props = defineProps({ form: Object, optional: Boolean, open: Boolean });
const young = computed(() => props.form.data.age_group === 'u18');
const all = computed(() => Object.entries(store.state.public.about).filter(([, q]) => !q.off && !q.apart && !q.place).map(([key, q]) => { const guardian = young.value && key.startsWith('contact_'); return { key, ...q, need: q.need || guardian, label: !guardian ? t(q.en, q.sw) : q.phone ? t('Parent or guardian’s phone', 'Simu ya mzazi au mlezi') : t('Parent or guardian’s name', 'Jina la mzazi au mlezi'), choices: q.options && Object.entries(q.options).filter(([v]) => !q.hide?.includes(v) || [props.form.data[key]].flat().includes(v)).map(([value, [sw, en]]) => ({ value, label: t(en, sw) })) }; }));
const rest = computed(() => all.value.filter((q) => !q.need)); const more = ref(props.open);
const shown = computed(() => [...all.value.filter((q) => q.need), ...(more.value || rest.value.some((q) => props.form.errors[q.key]) ? rest.value : [])]);
const flip = (k, v) => { const now = props.form.data[k] ?? []; props.form.data[k] = now.includes(v) ? now.filter((x) => x !== v) : [...now, v]; };
const HINTS = { children: () => t('Write 0 if you have none', 'Andika 0 kama huna'), church_role: () => t('Write "none" if you do not serve yet', 'Andika "sina" kama bado huhudumu'), profession: () => t('For example teacher, tailor, driver', 'Mfano: mwalimu, fundi cherehani, dereva') };
const must = (q) => q.need && !props.optional;
</script>

<template>
    <div class="d-grid gap-3"><p v-if="young" class="small mb-0">{{ t('For someone under 18, we need a parent or guardian who allows them to join.', 'Kwa aliye chini ya miaka 18, tunahitaji mzazi au mlezi anayemruhusu kujiunga.') }}</p>
        <div class="row g-3"><div v-for="q in shown" :key="q.key" :class="q.many ? 'col-12' : 'col-sm-6'">
            <fieldset v-if="q.many" class="many"><legend class="form-label fs-6 mb-1">{{ q.label }}</legend><div class="small text-secondary mb-2">{{ t('Choose one or more', 'Chagua moja au zaidi') }}</div><!-- Stops the form with the browser's own message while nothing is chosen. --><input v-if="must(q)" :value="form.data[q.key]?.join() ?? ''" class="guard" tabindex="-1" aria-hidden="true" required><div class="d-flex flex-wrap gap-2"><button v-for="o in q.choices" :key="o.value" type="button" class="pick" :class="{ on: form.data[q.key]?.includes(o.value) }" :aria-pressed="!!form.data[q.key]?.includes(o.value)" @click="flip(q.key, o.value)">{{ form.data[q.key]?.includes(o.value) ? '✓ ' : '' }}{{ o.label }}</button></div><div v-if="form.errors[q.key]" class="text-danger small mt-1">{{ form.errors[q.key] }}</div></fieldset>
            <FormField v-else :name="q.key" :form="form" :label="q.label" :type="q.phone ? 'tel' : q.number ? 'number' : 'text'" :inputmode="q.number ? 'numeric' : undefined" :empty="q.choices ? (must(q) ? t('Choose', 'Chagua') : t('Not answered', 'Sijajibu')) : undefined" :options="q.choices" :maxlength="q.max" :min="q.number ? 0 : undefined" :required="must(q)" :hint="HINTS[q.key]?.()" /></div></div>
        <button v-if="rest.length && shown.length < all.length" type="button" class="btn btn-outline-primary" @click="more = true">{{ t('More questions (optional)', 'Maswali mengine (si lazima)') }}</button></div>
</template>

<style scoped>.many { position: relative; } .guard { position: absolute; left: 1rem; bottom: 0; width: 1px; height: 1px; opacity: 0; border: 0; padding: 0; pointer-events: none; } .pick { min-height: 42px; padding: .3rem .9rem; border: 1px solid var(--t-act); border-radius: 21px; background: none; color: var(--t-act); font-weight: 700; } .pick.on { background: #1F6B61; color: #fff; }</style>

<script setup>
import { computed, ref, watch } from 'vue';
import { t } from '../i18n';
/** Part of a series, or standing alone. The next part number is filled in by itself, and the title too while nobody has written one. */
const props = defineProps({ form: Object, series: Array, items: Array, editing: Object });
const NEW = 'new';
const mode = ref(props.form.data.series_id ? 'series' : props.editing ? 'alone' : null);
const pick = ref(props.form.data.series_id ?? (props.series.length ? null : NEW));
const name = computed(() => (pick.value === NEW ? props.form.data.series_title : props.series.find((s) => s.id === pick.value)?.title) ?? '');
const next = computed(() => Math.max(0, ...props.items.filter((r) => r.series_id === pick.value && r.id !== props.editing?.id).map((r) => r.part)) + 1);
const auto = (n) => t(`${name.value}: part ${n}`, `${name.value}: sehemu ya ${n}`);
let last = null;
const suggest = () => { const d = props.form.data; if (props.editing || mode.value !== 'series' || !name.value || !d.part) return; if (!d.title || d.title === last) { last = auto(d.part); d.title = last; } };
watch([mode, pick], ([m, p], [, before]) => { const d = props.form.data; const on = m === 'series'; d.series_id = on && p !== NEW ? p : null; if (!on || p !== NEW) d.series_title = null; if (!on) { d.part = null; if (d.title === last) d.title = ''; return; } if (p !== before || !d.part) d.part = props.editing?.series_id === p ? props.editing.part : next.value; suggest(); }, { immediate: true });
watch(() => [props.form.data.series_title, props.form.data.part], suggest);
</script>

<template>
    <fieldset class="box"><legend class="form-label fs-6 mb-2">{{ t('What are you adding?', 'Unaongeza nini?') }}</legend>
        <div class="d-grid gap-2 two"><label :class="{ on: mode === 'series' }"><input v-model="mode" type="radio" name="mode" value="series" class="form-check-input" required><span><b>{{ t('Part of a series', 'Sehemu ya mfululizo wa somo') }}</b><small>{{ t('For example Baraka 1, 2, 3…', 'Mfano: Baraka 1, 2, 3…') }}</small></span></label><label :class="{ on: mode === 'alone' }"><input v-model="mode" type="radio" name="mode" value="alone" class="form-check-input"><span><b>{{ t('It stands alone', 'Iko peke yake') }}</b><small>{{ t('An announcement, or one teaching', 'Taarifa, au somo moja tu') }}</small></span></label></div>
        <div v-if="mode === 'series'" class="row g-3 mt-0"><div :class="pick === NEW ? 'col-12' : 'col-8'"><label class="form-label" for="f-pick">{{ t('Which series?', 'Mfululizo gani?') }}</label><select id="f-pick" v-model="pick" class="form-select" required><option :value="null" disabled>{{ t('Choose', 'Chagua') }}</option><option v-for="s in series" :key="s.id" :value="s.id">{{ s.title }}</option><option :value="NEW">{{ t('+ New series', '+ Mfululizo mpya') }}</option></select></div>
            <div v-if="pick === NEW" class="col-8"><FormField name="series_title" :form="form" :label="t('Name of the series', 'Jina la mfululizo')" :placeholder="t('e.g. Baraka', 'mf. Baraka')" maxlength="120" required /></div>
            <div class="col-4"><FormField name="part" type="number" min="1" max="500" inputmode="numeric" :form="form" :label="t('Part', 'Sehemu ya')" required /></div></div></fieldset>
</template>

<style scoped>
.two label { display: flex; gap: .7rem; padding: .7rem .8rem; border: 1px solid var(--bs-border-color); border-radius: .5rem; cursor: pointer; } .two label.on { border-color: var(--t-act); background: var(--c-soft); } .two input { flex: none; margin-top: .2rem; } .two small { display: block; color: var(--t-dim); } @media (min-width: 576px) { .two { grid-template-columns: 1fr 1fr; } }
</style>

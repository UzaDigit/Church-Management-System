<script setup>
import { computed, watch } from 'vue';
import { store } from '../store';
import { t } from '../i18n';
import PayHere from './PayHere.vue';
/** Which account the money went into. It decides the method. While KDTC has no accounts yet, only the method is asked. */
const props = defineProps({ form: Object, giving: Boolean });
const how = (m) => (m === 'Cash' ? t('Cash', 'Taslimu') : m === 'Bank' ? t('Bank', 'Benki') : m);
const list = computed(() => (props.giving ? store.state.pay_to : (store.state.accounts ?? []).filter((a) => a.is_open)).filter((a) => a.method !== 'Cash'));
const options = computed(() => [...list.value.map((a) => ({ value: a.id, label: a.name })), { value: 'cash', label: props.giving ? t('Cash, handed to the treasurer', 'Taslimu, kwa mhazini') : t('Cash', 'Taslimu') }]);
const chosen = computed({ get: () => props.form.data.account_id ?? (props.form.data.method === 'Cash' ? 'cash' : null), set: (v) => { props.form.data.account_id = v === 'cash' ? null : v; props.form.data.method = v === 'cash' ? 'Cash' : list.value.find((a) => a.id === v)?.method ?? null; } });
const one = computed(() => props.giving && list.value.find((a) => a.id === chosen.value));
watch(list, (l) => { if (l.length && !props.form.data.account_id && props.form.data.method !== 'Cash') chosen.value = l.length === 1 ? l[0].id : null; }, { immediate: true });
const error = computed(() => props.form.errors.account_id ?? props.form.errors.method);
</script>

<template>
    <div v-if="list.length"><label class="form-label" for="f-account_id">{{ giving ? t('Which KDTC account did you pay into?', 'Umelipa kwenye akaunti ipi ya KDTC?') : t('Received into which account?', 'Imeingia akaunti ipi?') }}</label><select id="f-account_id" v-model="chosen" class="form-select" :class="{ 'is-invalid': error }" required><option :value="null" disabled :label="t('Choose', 'Chagua')"></option><option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option></select><div v-if="error" class="invalid-feedback d-block">{{ error }}</div><PayHere v-if="one" class="mt-2" :accounts="[one]" /></div>
    <FormField v-else name="method" :form="form" :label="t('Paid by', 'Njia ya malipo')" :options="store.state.methods.map((m) => ({ value: m, label: how(m) }))" />
</template>

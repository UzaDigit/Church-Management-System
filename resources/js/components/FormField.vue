<script setup>
import { computed, ref } from 'vue';
import Icon from './Icon.vue';
import { t } from '../i18n';
// One labelled field with its error: text, textarea, select or checkbox.
const props = defineProps({ name: String, label: String, form: Object, type: { type: String, default: 'text' }, options: Array, empty: String, hint: String });
defineOptions({ inheritAttrs: false });
const id = computed(() => `f-${props.name}`);
const error = computed(() => props.form.errors[props.name]);
const seen = ref(false);   // a password the person chose to look at
</script>

<template>
    <div v-if="type === 'checkbox'" class="form-check">
        <input :id="id" v-model="form.data[name]" type="checkbox" class="form-check-input" :class="{ 'is-invalid': error }" v-bind="$attrs">
        <label :for="id" class="form-check-label">{{ label }}</label>
        <div v-if="error" class="invalid-feedback d-block">{{ error }}</div>
    </div>
    <div v-else>
        <label :for="id" class="form-label">{{ label }}</label>
        <select v-if="options" :id="id" v-model="form.data[name]" class="form-select" :class="{ 'is-invalid': error }" v-bind="$attrs">
            <!-- Its words are in the label: an option with text counts as answered, and "required" would let it pass. --><option v-if="empty !== undefined" :value="null" :label="empty"></option>
            <option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
        <textarea v-else-if="type === 'textarea'" :id="id" v-model="form.data[name]" rows="4" class="form-control" :class="{ 'is-invalid': error }" v-bind="$attrs"></textarea>
        <div v-else-if="type === 'password'" class="secret"><input :id="id" v-model="form.data[name]" :type="seen ? 'text' : 'password'" class="form-control" :class="{ 'is-invalid': error }" autocapitalize="none" autocorrect="off" spellcheck="false" v-bind="$attrs"><button type="button" :aria-label="seen ? t('Hide the password', 'Ficha nenosiri') : t('Show the password', 'Onyesha nenosiri')" :aria-pressed="seen" @click="seen = !seen"><Icon :name="seen ? 'eyeOff' : 'eye'" :size="22" /></button></div>
        <input v-else :id="id" v-model="form.data[name]" :type="type" class="form-control" :class="{ 'is-invalid': error }" v-bind="$attrs">
        <div v-if="error" class="invalid-feedback d-block">{{ error }}</div>
        <div v-else-if="hint" class="form-text">{{ hint }}</div>
    </div>
</template>

<style scoped>.secret { position: relative; } .secret input { padding-right: 52px; background-image: none; } .secret input::-ms-reveal { display: none; } .secret button { position: absolute; inset: 1px 1px 1px auto; width: 48px; display: grid; place-items: center; border: 0; border-radius: .5rem; background: none; color: var(--t-dim); } .secret button:hover { color: var(--t-deep); }</style>

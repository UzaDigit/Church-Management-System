<script setup>
import { computed } from 'vue';
// One labelled field with its error: text, textarea, select or checkbox.
const props = defineProps({ name: String, label: String, form: Object, type: { type: String, default: 'text' }, options: Array, empty: String, hint: String });
defineOptions({ inheritAttrs: false });
const id = computed(() => `f-${props.name}`);
const error = computed(() => props.form.errors[props.name]);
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
        <input v-else :id="id" v-model="form.data[name]" :type="type" class="form-control" :class="{ 'is-invalid': error }" v-bind="$attrs">
        <div v-if="error" class="invalid-feedback d-block">{{ error }}</div>
        <div v-else-if="hint" class="form-text">{{ hint }}</div>
    </div>
</template>

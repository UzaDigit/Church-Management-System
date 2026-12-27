<script setup>
import { ref } from 'vue';
import { say } from '../store';
import { fit } from '../picture';
import { t } from '../i18n';
/** Chooses a logo and gives it back as a small picture. */
const props = defineProps({ src: String, error: String }); const emit = defineEmits(['pick', 'clear']);
const busy = ref(false);
const choose = async (e) => { const file = e.target.files[0]; e.target.value = ''; if (!file) return; busy.value = true; try { emit('pick', await fit(file, 400)); } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); } finally { busy.value = false; } };
</script>

<template>
    <div><div class="d-flex align-items-center gap-3"><img v-if="props.src" :src="props.src" alt="" width="88" height="88" class="rounded border"><div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary" :class="{ disabled: busy }">{{ props.src ? t('Change the logo', 'Badili logo') : t('Add the logo', 'Weka logo') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="props.src" type="button" class="btn btn-sm btn-outline-danger" @click="emit('clear')">{{ t('Remove', 'Ondoa') }}</button></div></div><div v-if="props.error" class="text-danger small mt-1">{{ props.error }}</div></div>
</template>

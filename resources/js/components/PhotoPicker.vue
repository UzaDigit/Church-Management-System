<script setup>
import { ref } from 'vue';
import { act, me, say } from '../store';
import { crop } from '../picture';
import { t } from '../i18n';
const busy = ref(false);
async function choose(event) {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file) return;
    busy.value = true;
    try { const x = await crop(file, 400, 400, true); if (x) await act('POST', 'photo', { image: x }); } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); } finally { busy.value = false; }
}
</script>

<template>
    <div class="d-flex align-items-center gap-3">
        <Avatar :src="me.photo" :name="me.name" :size="84" />
        <div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary" :class="{ disabled: busy }">{{ me.photo ? t('Change photo', 'Badili picha') : t('Add photo', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="me.photo" type="button" class="btn btn-sm btn-outline-danger" @click="act('DELETE', 'photo')">{{ t('Remove', 'Ondoa') }}</button></div>
    </div>
</template>

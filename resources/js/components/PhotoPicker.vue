<script setup>
import { ref } from 'vue';
import { act, me, say } from '../store';
import { t } from '../i18n';
const busy = ref(false);
/** Cuts the middle square and makes it small, so a 5 MB phone picture becomes about 40 KB without its location data. */
async function choose(event) {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file) return;
    busy.value = true;
    const address = URL.createObjectURL(file);
    try {
        const image = new Image();
        image.src = address;
        await image.decode();
        const side = Math.min(image.naturalWidth, image.naturalHeight);
        const canvas = Object.assign(document.createElement('canvas'), { width: 400, height: 400 });
        const c = canvas.getContext('2d');
        c.fillStyle = '#fff'; c.fillRect(0, 0, 400, 400);
        c.drawImage(image, (image.naturalWidth - side) / 2, (image.naturalHeight - side) / 3, side, side, 0, 0, 400, 400);
        await act('POST', 'photo', { image: canvas.toDataURL('image/jpeg', 0.85) });
    } catch {
        say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.'));
    } finally { URL.revokeObjectURL(address); busy.value = false; }
}
</script>

<template>
    <div class="d-flex align-items-center gap-3">
        <Avatar :src="me.photo" :name="me.name" :size="84" />
        <div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary" :class="{ disabled: busy }">{{ me.photo ? t('Change photo', 'Badili picha') : t('Add photo', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="me.photo" type="button" class="btn btn-sm btn-outline-danger" @click="act('DELETE', 'photo')">{{ t('Remove', 'Ondoa') }}</button></div>
    </div>
</template>

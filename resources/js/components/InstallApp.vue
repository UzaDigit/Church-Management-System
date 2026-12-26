<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { t } from '../i18n';
const prompt = ref(window.kdtcInstall);
const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
const iphone = /iphone|ipad/i.test(navigator.userAgent);
const help = ref(false);
const listen = () => { prompt.value = window.kdtcInstall; };
onMounted(() => window.addEventListener('kdtc-install', listen));
onBeforeUnmount(() => window.removeEventListener('kdtc-install', listen));
async function install() {
    if (!prompt.value) { help.value = true; return; }
    prompt.value.prompt();
    await prompt.value.userChoice;
    prompt.value = window.kdtcInstall = null;
}
</script>

<template>
    <template v-if="!installed && (prompt || iphone)">
        <slot :install="install" />
        <AppModal v-if="help" :title="t('Install on iPhone', 'Weka kwenye iPhone')" @close="help = false">
            <ol class="mb-0"><li>{{ t('Open this page in Safari.', 'Fungua ukurasa huu kwenye Safari.') }}</li><li>{{ t('Tap the Share button.', 'Gusa kitufe cha Share.') }}</li><li>{{ t('Choose Add to Home Screen.', 'Chagua Add to Home Screen.') }}</li></ol>
        </AppModal>
    </template>
</template>

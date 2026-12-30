<script setup>
import { onMounted, ref } from 'vue';
import { canAlert, hasAlerts, phoneAlerts } from '../chat';
import { say } from '../store';
import { t } from '../i18n';
/** One button that lets this phone ring for messages and notices. Nothing is shown where the phone cannot, or when they are already on. */
const emit = defineEmits(['on']); defineProps({ bare: Boolean });
const on = ref(true); const busy = ref(false); const problem = ref('');
onMounted(async () => { on.value = !canAlert() || await hasAlerts().catch(() => false); });
const allow = async () => { busy.value = true; problem.value = ''; try { on.value = await phoneAlerts(true); if (on.value) { say(t('Notices are on for this phone', 'Taarifa zimewashwa kwenye simu hii')); emit('on'); } } catch (e) { problem.value = e.message; } finally { busy.value = false; } };
</script>

<template>
    <div v-if="!on" :class="bare ? '' : 'card'"><div :class="bare ? '' : 'card-body d-flex flex-wrap justify-content-between align-items-center gap-2'"><div v-if="!bare"><b>{{ t('Get notices on this phone', 'Pata taarifa kwenye simu hii') }}</b><div class="small">{{ t('Your phone rings also when KDTC is closed. The words are never shown on the locked screen.', 'Simu inalia hata KDTC ikiwa imefungwa. Maneno yenyewe hayaonekani kwenye skrini iliyofungwa.') }}</div></div><button type="button" class="btn btn-primary" :class="{ 'btn-sm': bare }" :disabled="busy" @click="allow">{{ t('Turn on', 'Washa') }}</button><p v-if="problem" class="text-danger small mt-2 mb-0">{{ problem }}</p></div></div>
</template>

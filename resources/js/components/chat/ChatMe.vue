<script setup>
import { onMounted, ref } from 'vue';
import { canAlert, change, chat, hasAlerts, loadList, phoneAlerts } from '../../chat';
import { say, useForm } from '../../store';
import { t } from '../../i18n';
/** One's own choices for the chat: when a leader can be reached, what others see, alerts on this phone, and who is blocked. */
const emit = defineEmits(['close']); const form = useForm({ hours: chat.me.hours ?? '', open: chat.me.open, photo: chat.me.photo, seen: chat.me.seen });
const alerts = ref(false); const busy = ref(false); onMounted(async () => { alerts.value = await hasAlerts().catch(() => false); });
const flip = async () => { busy.value = true; try { alerts.value = await phoneAlerts(!alerts.value); } catch (e) { say(e.message || t('Alerts could not be switched on here.', 'Taarifa hazikuwashwa hapa.')); } finally { busy.value = false; } };
const save = async () => { if (await form.send('PUT', 'chat/settings')) { loadList(); emit('close'); } };
const free = async (p) => { try { await change('POST', `block/${p.id}`, { on: false }); await loadList(); } catch (e) { say(e.message); } };
</script>

<template>
    <AppModal :title="t('My chat settings', 'Mipangilio yangu ya mazungumzo')" @close="$emit('close')"><div class="d-grid gap-4">
        <div v-if="canAlert()"><b>{{ t('Alerts on this phone', 'Taarifa kwenye simu hii') }}</b><p class="mb-2">{{ t('Your phone tells you who wrote, also when KDTC is closed. The words are never shown.', 'Simu inakuambia nani ameandika, hata KDTC ikiwa imefungwa. Maneno yenyewe hayaonyeshwi.') }}</p><button type="button" class="btn btn-sm" :class="alerts ? 'btn-outline-danger' : 'btn-primary'" :disabled="busy" @click="flip">{{ alerts ? t('Turn alerts off', 'Zima taarifa') : t('Turn alerts on', 'Washa taarifa') }}</button></div>
        <p v-else class="mb-0">{{ t('On an iPhone, first add KDTC to your home screen. Then alerts can be turned on here.', 'Kwenye iPhone, weka kwanza KDTC kwenye skrini ya mwanzo. Kisha taarifa zinaweza kuwashwa hapa.') }}</p>
        <form class="d-grid gap-3" @submit.prevent="save"><template v-if="chat.me.leads"><FormField name="open" type="checkbox" :form="form" :label="t('I am available for members now', 'Ninapatikana kwa wanachama kwa sasa')" /><FormField name="hours" :form="form" maxlength="120" :label="t('When members can reach me', 'Wakati ninapopatikana')" :placeholder="t('Monday to Friday, 9 to 5', 'Jumatatu hadi Ijumaa, saa 3 hadi 11')" /></template>
            <FormField v-if="chat.me.has_photo" name="photo" type="checkbox" :form="form" :label="t('Show my photo to people in the chat', 'Onyesha picha yangu kwa watu wa mazungumzo')" /><FormField name="seen" type="checkbox" :form="form" :label="t('Show when I am online and was last here', 'Onyesha nikiwa mtandaoni na nilipoonekana mwisho')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form>
        <div v-if="chat.blocked.length"><b>{{ t('Blocked by me', 'Niliowazuia') }}</b><div v-for="p in chat.blocked" :key="p.id" class="list-row"><span>{{ p.name }}</span><button type="button" class="btn btn-sm btn-outline-primary" @click="free(p)">{{ t('Unblock', 'Ondoa zuio') }}</button></div></div></div></AppModal>
</template>

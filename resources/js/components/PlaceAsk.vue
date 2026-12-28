<script setup>
import { onMounted, ref } from 'vue';
import { me, request, say, store } from '../store';
import { canPlace, where } from '../places';
import { t } from '../i18n';
/** Asks a member, clearly, whether the phone may tell KDTC their area. After a yes it is read again by itself; "Not now" asks again after a week. */
const open = ref(false); const busy = ref(false); const problem = ref(''); const KEY = `kdtc-place-${me.value.id}`;
const read = () => { try { return Number(localStorage.getItem(KEY)) || 0; } catch { return 0; } }; const wait = (hours) => { try { localStorage.setItem(KEY, Date.now() + hours * 36e5); } catch { /* private mode */ } };
const send = async (more = {}) => { const at = await where(); const r = await request('POST', 'my-place', { ...at, ...more }); store.state = r.state; wait(3); };
onMounted(async () => {
    if (me.value.place === 'no' || !canPlace() || Date.now() < read()) return;
    if (me.value.place === 'ask') { setTimeout(() => { open.value = me.value?.place === 'ask' && !document.querySelector('.modal'); }, 1500); return; }
    // Agreed before. A phone that would ask its owner again is not made to do so here; the profile has the button.
    const may = await navigator.permissions?.query({ name: 'geolocation' }).catch(() => null);
    if (!may || may.state === 'granted') send().catch(() => wait(1));
});
const yes = async () => { busy.value = true; problem.value = ''; try { await send({ agree: true }); open.value = false; say(t('Thank you. KDTC now knows your area.', 'Asante. KDTC sasa inajua eneo ulipo.')); } catch (e) { problem.value = e.message; } finally { busy.value = false; } };
const later = () => { wait(24 * 7); open.value = false; };
</script>

<template>
    <AppModal v-if="open" :title="t('Let KDTC know your area', 'Iruhusu KDTC kujua eneo ulipo')" @close="later"><div class="d-grid gap-3">
        <p class="mb-0">{{ t('It helps KDTC know where its members are, plan services near them, and keep accounts safe.', 'Inaisaidia KDTC kujua wanachama walipo, kupanga huduma karibu nao, na kulinda akaunti.') }}</p>
        <ul class="mb-0 ps-3"><li>{{ t('Only administrators see it, not other members.', 'Wasimamizi pekee wanaona, si wanachama wengine.') }}</li><li>{{ t('Your area is kept, about 1 km, not your exact house.', 'Linatunzwa eneo, kama km 1, si nyumba yako halisi.') }}</li><li>{{ t('It is read only while you use KDTC, and kept for 90 days.', 'Inasomwa ukiwa unatumia KDTC tu, na inatunzwa siku 90.') }}</li><li>{{ t('You can stop it in My profile at any time.', 'Unaweza kuacha wakati wowote kwenye Wasifu wangu.') }}</li></ul>
        <p v-if="problem" class="text-danger mb-0" role="alert">{{ problem }}</p>
        <button type="button" class="btn btn-primary" :disabled="busy" @click="yes">{{ busy ? t('Finding your area…', 'Inatafuta eneo…') : t('Allow', 'Ruhusu') }}</button><button type="button" class="btn btn-outline-primary" :disabled="busy" @click="later">{{ t('Not now', 'Si sasa') }}</button></div></AppModal>
</template>

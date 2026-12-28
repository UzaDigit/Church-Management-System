<script setup>
import { ref } from 'vue';
import { act, api, me, say, usePage } from '../store';
import { moment, t } from '../i18n';
import { canPlace, place, where } from '../places';
/** The member sees the same that administrators see about them. */
const page = usePage('my-logins', []); const busy = ref(false);
const flip = async () => { busy.value = true; try { if (me.value.place === 'on') await act('DELETE', 'my-place'); else await api('POST', 'my-place', { agree: true, ...await where() }); page.reload(); } catch (e) { say(e.message); } finally { busy.value = false; } };
</script>

<template>
    <div class="card"><div class="card-body"><h2 class="card-title">{{ t('Where my account was used', 'Akaunti yangu ilipotumika') }}</h2><p class="small text-secondary">{{ t('You and the administrators see this. The place comes from the internet and is approximate. If one is not yours, change your password.', 'Wewe na wasimamizi mnaona hii. Mahali panatokana na intaneti na ni makadirio. Kama kuna ambapo si wewe, badili nenosiri.') }}</p>
        <div v-if="me.place !== 'no' && canPlace()" class="mb-3"><b>{{ me.place === 'on' ? t('Your phone tells KDTC your area.', 'Simu yako inaiambia KDTC eneo ulipo.') : t('Your phone does not tell KDTC your area.', 'Simu yako haiiambii KDTC eneo ulipo.') }}</b><div><button type="button" class="btn btn-sm mt-2" :class="me.place === 'on' ? 'btn-outline-danger' : 'btn-primary'" :disabled="busy" @click="flip">{{ me.place === 'on' ? t('Stop, and delete those places', 'Acha, na ufute maeneo hayo') : t('Allow my location', 'Ruhusu mahali nilipo') }}</button></div></div>
        <div v-for="(r, i) in page.data" :key="i" class="list-row"><div><b>{{ place(r) }}</b><div class="small text-secondary">{{ r.device ?? '–' }}</div></div><span class="small">{{ moment(r.at) }}</span></div><p v-if="page.ready && !page.data.length" class="mb-0">{{ t('Nothing yet.', 'Bado hakuna.') }}</p></div></div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { me, useForm } from '../store';
import { t, today } from '../i18n';
import SalvationQuestion from './SalvationQuestion.vue';
/** For someone who said "not yet" when registering, or joined before the question was there. */
const now = computed(() => me.value.about); const again = ref(false);
const form = useForm({ saved: now.value?.saved ?? null, saved_when: null, saved_ready: now.value?.saved_ready ?? null });
const send = async () => { if (await form.send('PUT', 'about/salvation')) again.value = false; };
const prayed = () => { form.data.saved = 'yes'; form.data.saved_when = today().slice(0, 7); form.data.saved_ready = null; send(); };
</script>

<template>
    <div id="salvation" class="card"><div class="card-body"><h2 class="card-title">{{ t('Your salvation', 'Wokovu wako') }}</h2>
        <template v-if="now?.saved && !again"><p>{{ now.saved_ready === 'not_yet' ? t('You said you are not saved yet. You can come back to this whenever you are ready.', 'Umesema bado hujaokoka. Unaweza kurudi hapa wakati wowote ukiwa tayari.') : t('Someone from KDTC will contact you.', 'Mtu kutoka KDTC atawasiliana nawe.') }}</p>
            <div v-if="now.saved_ready === 'yes'" class="pray"><b>{{ t('You can receive Jesus right now. Pray this from your heart:', 'Unaweza kumpokea Yesu sasa hivi. Omba hivi kutoka moyoni:') }}</b><p class="my-2">{{ t('Lord Jesus, I have sinned and I need you. I believe that you died for me and rose again. I turn away from my sins. Forgive me, come into my life, and be my Lord and Saviour. Thank you for receiving me. Amen.', 'Bwana Yesu, nimetenda dhambi na ninakuhitaji. Ninaamini kuwa ulikufa kwa ajili yangu na ukafufuka. Ninaacha dhambi zangu. Nisamehe, ingia maishani mwangu, uwe Bwana na Mwokozi wangu. Asante kwa kunipokea. Amina.') }}</p><button class="btn btn-primary" :disabled="form.sending" @click="prayed">{{ t('I have prayed this today', 'Nimeomba hivi leo') }}</button></div>
            <button class="btn btn-sm btn-outline-primary mt-3" @click="again = true">{{ t('Read again or change the answer', 'Soma tena au badili jibu') }}</button></template>
        <form v-else class="d-grid gap-3" @submit.prevent="send"><SalvationQuestion :form="form" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><div><button class="btn btn-primary" :disabled="form.sending">{{ t('Send my answer', 'Tuma jibu langu') }}</button></div></form></div></div>
</template>

<style scoped>.pray { background: #fbeac4; border-radius: .5rem; padding: 1rem; }</style>

<script setup>
import { onMounted, ref, watch } from 'vue';
import { api } from '../store';
import { date, locale, t, today } from '../i18n';
import LegalText from './LegalText.vue';
/** First what it means to be saved, then the question. Fills saved, saved_when and saved_ready of the form. */
const props = defineProps({ form: Object });
const text = ref(null); const problem = ref('');
onMounted(async () => { try { text.value = await api('GET', 'public/legal/salvation'); } catch (e) { problem.value = e.message; } });
const old = props.form.data.saved_when ?? ''; const year = ref(old.slice(0, 4)); const month = ref(old.slice(5));
watch([() => props.form.data.saved, year, month], () => { const d = props.form.data; d.saved_when = d.saved === 'yes' && year.value ? `${year.value}${month.value ? '-' + month.value : ''}` : null; if (d.saved !== 'no') d.saved_ready = null; });
</script>

<template>
    <div class="d-grid gap-3"><p v-if="problem" class="text-danger mb-0">{{ problem }}</p><p class="mb-0">{{ t('First read what it means to be saved. Compare it with what you have known, then answer.', 'Soma kwanza maana ya kuokoka. Ilinganishe na ulivyokuwa ukijua, kisha ujibu.') }}</p>
        <div v-if="text" class="meaning"><LegalText :text="text[locale.lang]" /></div>
        <p class="mb-0"><a href="/safari" target="_blank">{{ t('Would you like to understand it better? Take the five-minute journey', 'Ungependa kuelewa zaidi? Pitia safari ya dakika tano') }}</a></p>
        <fieldset><legend class="h5">{{ t('By this meaning, are you saved?', 'Kwa maana hii, je, umeokoka?') }}</legend><div class="d-grid gap-2"><label class="choice" :class="{ on: form.data.saved === 'yes' }"><input v-model="form.data.saved" type="radio" name="saved" value="yes" class="form-check-input" required> {{ t('Yes, I am saved', 'Ndiyo, nimeokoka') }}</label><label class="choice" :class="{ on: form.data.saved === 'no' }"><input v-model="form.data.saved" type="radio" name="saved" value="no" class="form-check-input"> {{ t('Not yet', 'Bado') }}</label></div></fieldset>
        <div v-if="form.data.saved === 'yes'"><div class="fw-bold mb-1">{{ t('When were you saved?', 'Uliokoka lini?') }}</div><div class="row g-2"><div class="col-6"><label class="form-label small mb-1" for="sy">{{ t('Year', 'Mwaka') }}</label><input id="sy" v-model="year" type="number" inputmode="numeric" min="1930" :max="today().slice(0, 4)" class="form-control" :class="{ 'is-invalid': form.errors.saved_when }" required></div><div class="col-6"><label class="form-label small mb-1" for="sm">{{ t('Month (if you remember)', 'Mwezi (kama unakumbuka)') }}</label><select id="sm" v-model="month" class="form-select"><option value="">–</option><option v-for="n in 12" :key="n" :value="String(n).padStart(2, '0')">{{ date(`2026-${String(n).padStart(2, '0')}-01`, true).split(' ')[0] }}</option></select></div></div><div v-if="form.errors.saved_when" class="text-danger small mt-1">{{ form.errors.saved_when }}</div></div>
        <fieldset v-if="form.data.saved === 'no'"><legend class="h5">{{ t('Are you ready to be saved?', 'Je, uko tayari kuokoka?') }}</legend><div class="d-grid gap-2"><label v-for="[v, l] in [['yes', t('Yes, I am ready', 'Ndiyo, niko tayari')], ['talk', t('I would like to talk to someone first', 'Ningependa kuzungumza na mtu kwanza')], ['not_yet', t('Not yet', 'Bado')]]" :key="v" class="choice" :class="{ on: form.data.saved_ready === v }"><input v-model="form.data.saved_ready" type="radio" name="ready" :value="v" class="form-check-input" required> {{ l }}</label></div><p class="small text-secondary mb-0 mt-2">{{ t('Any answer is welcome. It does not stop you from joining.', 'Jibu lolote linakaribishwa. Halikuzuii kujiunga.') }}</p></fieldset>
        <p class="small text-secondary mb-0">{{ t('Seen by administrators and those who manage members. If you are ready or want to talk, those who care for members are told too.', 'Wanaona wasimamizi na wanaosimamia wanachama. Ukiwa tayari au ukitaka kuzungumza, wanaofuatilia wanachama pia wataarifiwa.') }}</p></div>
</template>

<style scoped>.meaning { border-left: 4px solid var(--k-gold); padding-left: 1rem; } .choice { display: flex; gap: .7rem; align-items: center; min-height: 48px; padding: .5rem .8rem; border: 1px solid var(--bs-border-color); border-radius: .5rem; font-weight: 700; cursor: pointer; } .choice.on { border-color: var(--t-act); background: var(--c-soft); } .choice input { flex: none; margin: 0; }</style>

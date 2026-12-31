<script setup>
import { computed, ref } from 'vue';
import { act, ask, me, usePage } from '../store';
import { word } from '../labels';
import { date, t, today, tr } from '../i18n';
import SignPad from './SignPad.vue';
/** The place where a person signs: the signature they kept, shown as it will stand on the report, or a new one. value() gives what is sent, or null when there is nothing yet. */
const props = defineProps({ plain: Boolean });   // plain: a member signs as a member, without a title
const page = usePage('my-signature', { image: null, kept: null });
const again = ref(false); const keep = ref(true); const pad = ref(null);
const kept = computed(() => page.data.image && !again.value);
const title = computed(() => (props.plain ? '' : me.value.office_key ? word('offices', me.value.office_key) : me.value.can.admin ? '' : tr(me.value, 'title')));
const value = () => { if (kept.value) return { saved: true }; const image = pad.value?.value(); return image ? { image, keep: keep.value } : null; };
const forget = async () => { if (await ask(t('Delete your saved signature? Reports you have signed keep theirs.', 'Ufute saini yako iliyohifadhiwa? Ripoti ulizosaini zinabaki na saini zake.')) && await act('DELETE', 'my-signature')) { again.value = false; page.reload(); } };
defineExpose({ value });
</script>

<template>
    <p v-if="!page.ready" class="mb-0">{{ page.problem || t('Opening…', 'Inafungua…') }}</p>
    <div v-else class="sign"><template v-if="page.data.image"><p class="mb-0"><b>{{ t('Use your saved signature, or sign again?', 'Utumie saini yako iliyohifadhiwa, au usaini upya?') }}</b></p>
            <div class="two" role="group"><button type="button" :aria-pressed="!again" @click="again = false">{{ t('Use the saved one', 'Tumia iliyopo') }}</button><button type="button" :aria-pressed="again" @click="again = true">{{ t('Sign again', 'Saini upya') }}</button></div></template>
        <figure v-if="kept"><small>{{ t('This is how it will look', 'Itaonekana hivi') }}</small><img :src="page.data.image" :alt="t('Your saved signature', 'Saini yako iliyohifadhiwa')"><figcaption><b>{{ me.name }}</b><span>{{ [title, date(today())].filter(Boolean).join(' · ') }}</span></figcaption></figure>
        <button v-if="kept" type="button" class="btn btn-link btn-sm p-0 text-danger" @click="forget">{{ t('Delete the saved signature', 'Futa saini iliyohifadhiwa') }}</button>
        <template v-if="!kept"><SignPad ref="pad" /><div class="form-check"><input id="si-keep" v-model="keep" type="checkbox" class="form-check-input"><label for="si-keep" class="form-check-label">{{ t('Keep this signature for next time. Only you can see and use it.', 'Hifadhi saini hii kwa wakati mwingine. Ni wewe tu unayeiona na kuitumia.') }}</label></div></template></div>
</template>

<style scoped>
.sign { display: grid; gap: .7rem; grid-template-columns: minmax(0, 1fr); justify-items: start; } .sign > div { width: 100%; } .two { display: grid; grid-template-columns: 1fr 1fr; gap: .3rem; max-width: 420px; padding: .3rem; border-radius: .8rem; background: var(--c-track); } .two button { min-height: 44px; padding: .2rem .5rem; border: 0; border-radius: .6rem; background: none; color: inherit; font: inherit; font-weight: 700; line-height: 1.15; } .two [aria-pressed='true'] { background: var(--k-act); color: #fff; }
figure { width: 100%; max-width: 420px; margin: 0; padding: .7rem 1rem .8rem; border: 1px solid var(--c-line); border-radius: .7rem; background: #fff; color: #142e36; } figure small { display: block; color: #4b656c; } img { display: block; height: 84px; max-width: 100%; object-fit: contain; object-position: left bottom; } figcaption { margin-top: .35rem; padding-top: .35rem; border-top: 1px solid #1f6b61; line-height: 1.3; } figcaption span { display: block; color: #4b656c; }
</style>

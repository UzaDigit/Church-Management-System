<script setup>
import { computed, ref, watch } from 'vue';
import { say, useForm, usePage } from '../store';
import { crop } from '../picture';
import { t, tr } from '../i18n';
/** An appointed leader's own words and photo for the public page. */
const page = usePage('my-public-profile', { leader: null }); const l = computed(() => page.data.leader);
const form = useForm({ name: '', bio_sw: '', bio_en: '', agreed: false, image: null, no_photo: false }); const busy = ref(false);
const fresh = () => form.reset({ name: l.value.name, bio_sw: l.value.bio_sw ?? '', bio_en: l.value.bio_en ?? '', agreed: l.value.agreed, image: null, no_photo: false });
watch(() => page.ready, (r) => r && fresh(), { immediate: true });
const seen = computed(() => form.data.image ?? (form.data.no_photo ? null : l.value?.photo));
const choose = async (e) => { const file = e.target.files[0]; e.target.value = ''; if (!file) return; busy.value = true; try { const x = await crop(file, 600, 750); if (x) { form.data.image = x; form.data.no_photo = false; } } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); } finally { busy.value = false; } };
const save = async () => { if (await form.send('PUT', 'my-public-profile')) { await page.reload(); fresh(); } };
</script>

<template>
    <div v-if="l" id="public-profile" class="card"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-2"><h2 class="card-title mb-1">{{ t('My public profile', 'Wasifu wangu wa umma') }}</h2><span class="badge align-self-start" :class="!l.shown ? 'b-plain' : l.agreed ? 'b-ok' : 'b-wait'">{{ !l.shown ? t('Hidden by the administrator', 'Umefichwa na msimamizi') : l.agreed ? t('On the public page', 'Unaonekana kwa umma') : t('Not public yet', 'Bado hauonekani') }}</span></div>
        <p class="small text-secondary">{{ (l.is_head ? t('Visitors see it on the first page under "Our Visionary Leader".', 'Wageni wanauona kwenye ukurasa wa mwanzo, "Kiongozi wetu wa Maono".') : l.team === 'leadership' ? t('Visitors see it on the first page under "Our leadership".', 'Wageni wanauona kwenye ukurasa wa mwanzo, "Uongozi wetu".') : t('Visitors see it on the first page under "Our management".', 'Wageni wanauona kwenye ukurasa wa mwanzo, "Menejimenti yetu".')) + t(' Your role: ', ' Nafasi yako: ') }}<b>{{ tr(l, 'role') }}</b></p>
        <form class="d-grid gap-3" @submit.prevent="save"><div class="d-flex align-items-center gap-3"><img v-if="seen" :src="seen" alt="" width="88" height="110" class="rounded" style="object-fit: cover"><div class="d-grid gap-2"><div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary" :class="{ disabled: busy }">{{ seen ? t('Change photo', 'Badili picha') : t('Add photo', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="seen" type="button" class="btn btn-sm btn-outline-danger" @click="form.data.image = null; form.data.no_photo = true">{{ t('Remove', 'Ondoa') }}</button></div><span class="small text-secondary">{{ t('Best: an upright photo, face near the top.', 'Bora: picha ya wima, uso ukiwa juu.') }}</span></div></div><p v-if="form.errors.image" class="text-danger small mb-0">{{ form.errors.image }}</p>
            <FormField name="name" :form="form" :label="t('Name, with title', 'Jina, pamoja na cheo')" maxlength="120" required /><FormField name="bio_sw" type="textarea" :form="form" :label="t('About you, in Swahili', 'Maelezo mafupi kukuhusu, kwa Kiswahili')" :hint="t('Two or three sentences are enough.', 'Sentensi mbili au tatu zinatosha.')" maxlength="900" /><FormField name="bio_en" type="textarea" :form="form" :label="t('In English (optional)', 'Kwa Kiingereza (si lazima)')" maxlength="900" />
            <FormField name="agreed" type="checkbox" :form="form" :label="t('I agree to appear on the public page of KDTC. I can remove myself at any time.', 'Nakubali kuonekana kwenye ukurasa wa umma wa KDTC. Ninaweza kujiondoa wakati wowote.')" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending || busy">{{ t('Save my public profile', 'Hifadhi wasifu wa umma') }}</button></form></div></div>
</template>

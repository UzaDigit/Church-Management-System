<script setup>
import { nextTick, ref } from 'vue';
import { useForm, usePage } from '../store';
import { clock, date, dayName, named, t, tr } from '../i18n';
import LegalText from './LegalText.vue';
import ProgrammeFields from './ProgrammeFields.vue';
/** Everything visitors read about one programme, in both languages. Day and time stay in the calendar and in System setup. */
const props = defineProps({ programme: Object });
const emit = defineEmits(['close', 'saved']);
const p = props.programme; const weekly = p.weekday !== undefined;
const KEYS = [...(weekly ? [] : ['details_sw', 'details_en']), 'about_sw', 'about_en', 'meeting_url', 'coordinator', 'coordinator_phone'];
const form = useForm({}); form.reset({ ...Object.fromEntries(KEYS.map((k) => [k, p[k] ?? ''])), ...(weekly ? {} : { study_class_id: p.class?.id ?? null }), image: null, no_image: false, image_en: null, no_image_en: false });
const classes = usePage('public/classes', { classes: [] });
const lang = ref('sw'); const seeing = ref(false);
const LANGS = [['sw', 'Kiswahili'], ['en', 'English']];
/** Starts a heading or a list item on a new line where the cursor is. */
const put = async (mark) => {
    const k = `about_${lang.value}`; const box = document.getElementById(`f-${k}`); const text = form.data[k] ?? '';
    const at = box?.selectionStart ?? text.length; const start = text.lastIndexOf('\n', at - 1) + 1; const empty = !text.slice(start, at).trim();
    const add = empty ? mark : `\n${mark}`; const from = empty ? start : at;
    form.data[k] = text.slice(0, from) + add + text.slice(at);
    await nextTick(); box?.focus(); box?.setSelectionRange(from + add.length, from + add.length);
};
const save = async () => {
    for (const k of KEYS) form.data[k] ||= null;
    if (await form.send('PUT', `programmes/${weekly ? 'weekly' : 'activity'}/${p.id}`)) { emit('saved'); return; }
    const bad = Object.keys(form.errors)[0]; if (/_(sw|en)$/.test(bad ?? '')) { lang.value = bad.slice(-2); seeing.value = false; }
};
</script>

<template>
    <AppModal wide :title="tr(p, 'title')" @close="emit('close')"><form class="d-grid gap-3" @submit.prevent="save">
        <div class="link"><FormField name="meeting_url" type="url" :form="form" :label="t('Online meeting link', 'Link ya mkutano wa mtandaoni')" placeholder="https://meet.google.com/…" maxlength="500" :disabled="!p.start_time && !weekly" :hint="weekly ? t(`Google Meet, Zoom or YouTube. Every ${dayName(p.weekday)} at ${clock(p.start_time)} the button “Join now” opens by itself.`, `Google Meet, Zoom au YouTube. Kila ${dayName(p.weekday)} ${clock(p.start_time)} kitufe cha “Jiunge sasa” kitafunguka chenyewe.`) : p.start_time ? t(`On ${date(p.starts_on)} at ${clock(p.start_time)} the button “Join now” opens by itself.`, `${date(p.starts_on)}, ${clock(p.start_time)}, kitufe cha “Jiunge sasa” kitafunguka chenyewe.`) : t('Set the day and the time in the calendar first.', 'Weka kwanza siku na saa kwenye kalenda.')" /></div>
        <div class="d-flex flex-wrap gap-2"><button v-for="[k, l] in LANGS" :key="k" type="button" class="btn btn-sm" :class="lang === k ? 'btn-dark' : 'btn-outline-primary'" :aria-pressed="lang === k" @click="lang = k">{{ l }}</button><button type="button" class="btn btn-sm btn-outline-primary ms-auto" @click="seeing = !seeing">{{ seeing ? t('Edit', 'Hariri') : t('Preview', 'Ona litakavyoonekana') }}</button></div>
        <div v-if="seeing" class="seen"><p v-if="form.data[`details_${lang}`]" class="fw-bold">{{ form.data[`details_${lang}`] }}</p><LegalText :text="form.data[`about_${lang}`]" /></div>
        <template v-else><FormField v-if="!weekly" :key="'d' + lang" :name="`details_${lang}`" type="textarea" rows="2" :form="form" :label="t('Short words on the card', 'Maneno mafupi ya kwenye kadi')" maxlength="2000" />
            <div><FormField :key="lang" :name="`about_${lang}`" type="textarea" rows="13" :form="form" :label="t('Full description', 'Maelezo kamili')" maxlength="12000" /><div class="d-flex flex-wrap align-items-center gap-2 mt-2"><button type="button" class="btn btn-sm btn-outline-primary" @click="put('## ')">{{ t('Add a heading', 'Weka kichwa') }}</button><button type="button" class="btn btn-sm btn-outline-primary" @click="put('- ')">{{ t('Add a list item', 'Weka orodha') }}</button><span class="small text-secondary ms-auto">{{ (form.data[`about_${lang}`] ?? '').length.toLocaleString('en-US') }} / 12,000</span></div><div class="form-text">{{ t('A new line starts a new paragraph. If one language is empty, the other is shown.', 'Mstari mpya unaanza aya mpya. Lugha moja ikiwa wazi, itaonekana nyingine.') }}</div></div></template>
        <FormField v-if="!weekly" name="study_class_id" :form="form" :label="t('Class of this programme', 'Darasa la programu hii')" :empty="t('No class', 'Haina darasa')" :options="classes.data.classes.map((c) => ({ value: c.id, label: `${named(c)} (${date(c.starts_on)})` }))" :hint="t('Read more will show a button that takes visitors to this class to enrol.', 'Soma zaidi itaonyesha kitufe kinachompeleka mgeni kwenye darasa hili ajiunge.')" />
        <ProgrammeFields :form="form" :now="p" />
        <p v-if="form.problem || Object.keys(form.errors).length" class="text-danger mb-0">{{ form.problem || Object.values(form.errors)[0] }}</p>
        <button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal>
</template>

<style scoped>.link { background: var(--c-note); border-radius: .6rem; padding: .8rem 1rem; } .seen { background: var(--c-soft); border-radius: .6rem; padding: 1rem 1.1rem; min-height: 9rem; overflow-wrap: anywhere; }</style>

<script setup>
import { shrink } from '../pictures';
import { t } from '../i18n';
/** Pictures (one for each language) and coordinator of a programme, in the event form and the weekly event form. now: the event itself, with the pictures it has. */
const props = defineProps({ form: Object, now: Object });
const LANGS = [['image', 'no_image', 'picture_sw', 'Kiswahili'], ['image_en', 'no_image_en', 'picture_en', 'English']];
const seen = ([put, gone, has]) => props.form.data[put] ?? (props.form.data[gone] ? null : props.now?.[has]);
const choose = async (e, [put, gone]) => { const f = e.target.files[0]; e.target.value = ''; const x = f && await shrink(f, 1280, 720); if (x) { props.form.data[put] = x; props.form.data[gone] = false; } };
// A picture lent by another day cannot be removed here, only replaced.
const own = (x) => seen(x) && seen(x) !== props.now?.lent?.[x[2]];
const clear = ([put, gone]) => { props.form.data[put] = null; props.form.data[gone] = true; };
</script>

<template>
    <div><div class="form-label">{{ t('Pictures for the public page', 'Picha za ukurasa wa umma') }}</div><div class="two"><div v-for="x in LANGS" :key="x[0]" class="one"><b class="small">{{ x[3] }}</b><img v-if="seen(x)" :src="seen(x)" :alt="t('Picture in ', 'Picha ya ') + x[3]"><span v-else class="none">{{ t('No picture', 'Hakuna picha') }}</span><div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary">{{ seen(x) ? t('Change', 'Badili') : t('Add picture', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" :aria-label="`${t('Picture in', 'Picha ya')} ${x[3]}`" @change="choose($event, x)"></label><button v-if="own(x)" type="button" class="btn btn-sm btn-outline-danger" :aria-label="`${t('Remove', 'Ondoa')}: ${x[3]}`" @click="clear(x)">{{ t('Remove', 'Ondoa') }}</button></div><p v-if="form.errors[x[0]]" class="text-danger small mb-0">{{ form.errors[x[0]] }}</p></div></div>
        <div class="form-text">{{ t('Each reader sees the picture of their language. With one picture only, everyone sees it. Best size: 1280 × 720. Without any, the day is shown large.', 'Kila msomaji ataona picha ya lugha yake. Ukiweka moja tu, wote wataiona hiyo. Ukubwa bora: 1280 × 720. Bila picha, siku itaonekana kwa ukubwa.') }}</div></div>
    <div class="row g-3"><div class="col-sm-6"><FormField name="coordinator" :form="form" :label="t('Coordinator', 'Mratibu')" maxlength="120" /></div><div class="col-sm-6"><FormField name="coordinator_phone" type="tel" :form="form" :label="t('Coordinator’s phone (visitors see it)', 'Simu ya mratibu (wageni wataiona)')" placeholder="07XX XXX XXX" /></div></div>
</template>

<style scoped>
.two { display: grid; grid-template-columns: 1fr 1fr; gap: .9rem; } .one { display: grid; gap: .4rem; align-content: start; min-width: 0; } .one img, .none { width: 100%; aspect-ratio: 16 / 9; border-radius: .5rem; object-fit: cover; } .none { display: grid; place-items: center; border: 1px dashed var(--c-line); color: var(--bs-secondary-color); font-size: .9rem; }
</style>

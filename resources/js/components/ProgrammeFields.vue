<script setup>
import { computed } from 'vue';
import { shrink } from '../pictures';
import { t } from '../i18n';
/** Picture and coordinator of a programme, in the event form and the weekly session form. */
const props = defineProps({ form: Object, now: String });
const seen = computed(() => props.form.data.image ?? (props.form.data.no_image ? null : props.now));
const choose = async (e) => { const f = e.target.files[0]; e.target.value = ''; const x = f && await shrink(f); if (x) { props.form.data.image = x; props.form.data.no_image = false; } };
</script>

<template>
    <div><div class="form-label">{{ t('Picture for the public page', 'Picha ya ukurasa wa umma') }}</div><img v-if="seen" :src="seen" alt="" class="w-100 rounded mb-2" style="aspect-ratio: 16 / 9; object-fit: cover"><div class="d-flex flex-wrap gap-2"><label class="btn btn-sm btn-outline-primary">{{ seen ? t('Change picture', 'Badili picha') : t('Add picture', 'Weka picha') }}<input type="file" accept="image/*" class="visually-hidden" @change="choose"></label><button v-if="seen" type="button" class="btn btn-sm btn-outline-danger" @click="form.data.image = null; form.data.no_image = true">{{ t('Remove', 'Ondoa') }}</button></div><div class="form-text">{{ t('Best size: 1280 × 720. Without a picture, the date is shown large.', 'Ukubwa bora: 1280 × 720. Bila picha, tarehe itaonekana kwa ukubwa.') }}</div><p v-if="form.errors.image" class="text-danger small mb-0">{{ form.errors.image }}</p></div>
    <div class="row g-3"><div class="col-sm-6"><FormField name="coordinator" :form="form" :label="t('Coordinator', 'Mratibu')" maxlength="120" /></div><div class="col-sm-6"><FormField name="coordinator_phone" type="tel" :form="form" :label="t('Coordinator’s phone (visitors see it)', 'Simu ya mratibu (wageni wataiona)')" placeholder="07XX XXX XXX" /></div></div>
</template>

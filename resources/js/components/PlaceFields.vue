<script setup>
import { computed, ref, watch } from 'vue';
import { REGIONS } from '../labels';
import { t } from '../i18n';
/** Region, district, ward and street, each from the one before. A name that is missing from the list can be written. */
const props = defineProps({ form: Object, optional: Boolean, noStreet: Boolean, noWard: Boolean });
const OUT = 'Nje ya Tanzania'; const OTHER = '__other';
const data = ref(null); const waiting = ref(false); const failed = ref(false);
const d = computed(() => props.form.data); const abroad = computed(() => d.value.region === OUT);
const written = ref({ district: false, ward: false, street: false });
const names = (o) => (o ? Object.keys(o) : []);
const lists = computed(() => { const districts = names(data.value); const wards = written.value.district ? [] : names(data.value?.[d.value.district]); return { district: districts, ward: wards, street: written.value.district || written.value.ward ? [] : data.value?.[d.value.district]?.[d.value.ward] ?? [] }; });
const above = { district: 'region', ward: 'district', street: 'ward' };
// A field is written by hand when the list has nothing for it, or the person said it is not there.
const byHand = (k) => abroad.value || failed.value || written.value.district || written.value[k] || (k === 'street' && written.value.ward) || (d.value[above[k]] && !waiting.value && !lists.value[k].length);
const load = async (region) => { data.value = null; failed.value = false; if (!region || region === OUT) return; waiting.value = true; try { const answer = await fetch(`/places/${region.toLowerCase().replaceAll(' ', '-')}.json`); if (!answer.ok) throw new Error(); const got = await answer.json(); if (d.value.region === region) data.value = got; } catch { failed.value = d.value.region === region; } finally { waiting.value = false; } };
const clear = (...keys) => keys.forEach((k) => { if (k in d.value) d.value[k] = null; written.value[k] = false; });
// Addresses from before the lists are one text in the district, as "Ilala, Kitunda": the parts that are in the lists are chosen, the rest is asked again.
const same = (a, b) => a.trim().toLowerCase() === b.trim().toLowerCase(); const old = ref('');
const settle = () => {
    const was = d.value.district; if (!was || d.value.ward || !data.value || !('ward' in d.value) || names(data.value).includes(was)) return;
    const parts = was.split(/[,/;-]/).map((p) => p.replace(/\b(wilaya|kata|mtaa|district|ward)\b( ya)?/gi, '').trim()).filter(Boolean); const all = names(data.value);
    const inWard = (k) => names(data.value[k]).find((w) => !same(w, k) && parts.some((p) => same(p, w)));   // a ward may have the name of its district
    const found = all.find((k) => parts.some((p) => same(p, k))) ?? (all.filter(inWard).length === 1 ? all.find(inWard) : null);
    d.value.district = found ?? null; old.value = was; if (!found) return;
    const ward = inWard(found); if (!ward) return;
    d.value.ward = ward; if ('street' in d.value && !d.value.street) d.value.street = data.value[found][ward].find((n) => parts.some((p) => same(p, n) && !same(p, ward) && !same(p, found))) ?? null;
};
// What is already saved but not in the list stays, as a written name.
watch(() => d.value.region, async (now, before) => { if (before !== undefined && now !== before) clear('district', 'ward', 'street'); old.value = ''; await load(now); settle(); for (const k of ['district', 'ward', 'street']) if (d.value[k] && !abroad.value && data.value && !lists.value[k].includes(d.value[k])) written.value[k] = true; }, { immediate: true });
const choose = (k, value) => { const below = { district: ['ward', 'street'], ward: ['street'], street: [] }[k]; clear(k, ...below); if (value === OTHER) written.value[k] = true; else d.value[k] = value || null; };
const LABELS = computed(() => (abroad.value ? { district: t('Country', 'Nchi'), ward: t('City or town', 'Mji au jiji'), street: t('Street (optional)', 'Mtaa (si lazima)') } : { district: t('District', 'Wilaya'), ward: t('Ward', 'Kata'), street: t('Street or village', 'Mtaa au kijiji') }));
const keys = computed(() => ['district', ...(props.noWard ? [] : ['ward']), ...(props.noStreet || props.noWard ? [] : ['street'])]);
const must = (k) => !props.optional && !(abroad.value && k === 'street');
</script>

<template>
    <div class="row g-3"><div class="col-sm-6"><FormField name="region" :form="form" :label="t('Region', 'Mkoa')" :empty="t('Choose', 'Chagua')" :options="REGIONS.map((r) => ({ value: r, label: r === OUT ? t('Outside Tanzania', r) : r }))" :required="!optional" /></div>
        <div v-for="k in keys" :key="k" class="col-sm-6"><label class="form-label" :for="`f-${k}`">{{ LABELS[k] }}</label>
            <template v-if="byHand(k)"><input :id="`f-${k}`" v-model="d[k]" class="form-control" :class="{ 'is-invalid': form.errors[k] }" maxlength="120" :required="must(k)" :placeholder="t('Write it here', 'Andika hapa')"><button v-if="written[k] && lists[k].length" type="button" class="btn btn-link btn-sm p-0 mt-1" @click="clear(k)">{{ t('Back to the list', 'Rudi kwenye orodha') }}</button></template>
            <select v-else :id="`f-${k}`" class="form-select" :class="{ 'is-invalid': form.errors[k] }" :value="d[k] ?? ''" :required="must(k)" @change="choose(k, $event.target.value)"><option value="">{{ waiting ? t('Loading…', 'Inapakia…') : d[above[k]] ? t('Choose', 'Chagua') : { district: t('Choose the region first', 'Chagua mkoa kwanza'), ward: t('Choose the district first', 'Chagua wilaya kwanza'), street: t('Choose the ward first', 'Chagua kata kwanza') }[k] }}</option><option v-for="n in lists[k]" :key="n" :value="n">{{ n }}</option><option v-if="lists[k].length" :value="OTHER">{{ t('Not in the list: write it', 'Haipo kwenye orodha: andika') }}</option></select>
            <div v-if="form.errors[k]" class="invalid-feedback d-block">{{ form.errors[k] }}</div></div>
        <p v-if="old && keys.some((k) => !d[k])" class="col-12 mb-0 small">{{ t(`You wrote before: ${old}. Choose what is left from the lists.`, `Uliandika awali: ${old}. Chagua yaliyobaki kwenye orodha.`) }}</p></div>
</template>

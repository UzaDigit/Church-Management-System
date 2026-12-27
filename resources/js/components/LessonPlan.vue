<script setup>
import { ref } from 'vue';
import { useForm } from '../store';
import { t, tr } from '../i18n';
/** The usual topics and scriptures of the ten weeks of the Purpose Discovery Journey. */
const props = defineProps({ lessons: Array });
const emit = defineEmits(['saved']);
const open = ref(false); const form = useForm({ lessons: [] });
const start = () => { form.reset({ lessons: props.lessons.map((l) => ({ ...l })) }); open.value = true; };
const save = async () => { if (await form.send('PUT', 'settings/lessons')) { open.value = false; emit('saved'); } };
const F = () => [['title_sw', t('Topic, Swahili', 'Mada, Kiswahili'), true], ['title_en', t('Topic, English', 'Mada, Kiingereza'), true], ['verse', t('Scripture, Swahili', 'Andiko, Kiswahili')], ['verse_en', t('Scripture, English', 'Andiko, Kiingereza')]];
</script>

<template>
    <div class="card h-100"><div class="card-body"><div class="d-flex justify-content-between align-items-start gap-2 mb-2"><h2 class="card-title mb-0">{{ t('The ten weeks', 'Wiki kumi') }}</h2><button class="btn btn-sm btn-primary" @click="start">{{ t('Change', 'Badili') }}</button></div>
        <ol class="mb-0 ps-4"><li v-for="l in lessons" :key="l.week">{{ tr(l, 'title') }} <span class="small text-secondary">{{ t(l.verse_en || l.verse, l.verse) }}</span></li></ol>
        <AppModal v-if="open" wide :title="t('The ten weeks', 'Wiki kumi')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="save"><p class="small text-secondary mb-0">{{ t('These are the usual topics of every journey class. A week that a teacher named differently keeps its own. The ready pictures have the topic written on them, so a week whose topic you change here shows no ready picture until the teacher adds one.', 'Hizi ni mada za kawaida za kila darasa la safari. Wiki ambayo mwalimu aliipa jina lingine inabaki na lake. Picha zilizo tayari zina mada iliyoandikwa, hivyo wiki utakayobadili mada hapa haitakuwa na picha hiyo hadi mwalimu aweke nyingine.') }}</p>
            <fieldset v-for="(l, i) in form.data.lessons" :key="l.week" class="week"><legend class="h5 mb-1">{{ t('Week', 'Wiki') }} {{ l.week }}</legend><div v-for="[k, label, need] in F()" :key="k"><label class="form-label small mb-1" :for="`l${i}${k}`">{{ label }}</label><input :id="`l${i}${k}`" v-model="l[k]" class="form-control" :class="{ 'is-invalid': form.errors[`lessons.${i}.${k}`] }" maxlength="120" :required="need"></div></fieldset>
            <p v-if="form.problem || Object.keys(form.errors).length" class="text-danger mb-0">{{ form.problem || Object.values(form.errors)[0] }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></AppModal></div></div>
</template>

<style scoped>.week { display: grid; gap: .6rem; padding-bottom: 1rem; border-bottom: 1px solid var(--bs-border-color); } @media (min-width: 576px) { .week { grid-template-columns: 1fr 1fr; } .week legend { grid-column: 1 / -1; } }</style>

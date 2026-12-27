<script setup>
import { me, useForm } from '../store';
import { blank, tidy } from '../about';
import { date, t } from '../i18n';
import AboutFields from './AboutFields.vue';
const form = useForm(blank(me.value.about));
const save = () => { tidy(form.data); form.send('PUT', 'about'); };
</script>

<template><div id="about" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('About you', 'Kukuhusu') }}</h2><p class="small text-secondary">{{ t('This helps KDTC prepare teaching and help that suit you. Only administrators and those who manage members see it.', 'Hii inaisaidia KDTC kuandaa mafundisho na msaada unaokufaa. Wanaona wasimamizi na wanaosimamia wanachama tu.') }}<template v-if="me.about"> {{ t('Last confirmed ', 'Ulihakiki mara ya mwisho ') + date(me.about.on) }}.</template></p><form class="d-grid gap-3" @submit.prevent="save"><AboutFields :form="form" open /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><div><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></div></form></div></div></template>

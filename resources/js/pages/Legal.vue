<script setup>
import { ref, watch } from 'vue';
import AuthLayout from '../layouts/AuthLayout.vue';
import LegalText from '../components/LegalText.vue';
import { api } from '../store';
import { date, locale, t } from '../i18n';
const props = defineProps({ name: String });
const data = ref(null); const problem = ref('');
watch(() => props.name, async (n) => { data.value = null; problem.value = ''; try { data.value = await api('GET', `public/legal/${n}`); } catch (e) { problem.value = e.message; } }, { immediate: true });
</script>

<template>
    <AuthLayout :width="760"><h1>{{ name === 'terms' ? t('Terms and conditions', 'Vigezo na masharti') : t('Privacy policy', 'Sera ya faragha') }}</h1><p v-if="problem" class="text-danger">{{ problem }}</p>
        <template v-if="data"><p class="text-secondary">{{ t('Version of ', 'Toleo la ') + date(data.on) }}</p><LegalText :text="data[locale.lang]" /></template></AuthLayout>
</template>

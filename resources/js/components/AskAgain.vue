<script setup>
import { me, useForm } from '../store';
import { t } from '../i18n';
import HelpLine from './HelpLine.vue';
/** For someone who was not accepted: the reason, their details to correct, and the request once more. */
const form = useForm({ name: me.value.name, church: me.value.church, email: me.value.email });
</script>

<template>
    <div class="card" style="max-width: 640px"><form class="card-body d-grid gap-3" @submit.prevent="form.send('POST', 'membership/again')"><h1 class="h2 mb-0">{{ t('Your request was not accepted yet', 'Ombi lako bado halijakubaliwa') }}</h1><p class="mb-0"><b>{{ t('Reason: ', 'Sababu: ') }}</b>{{ me.declined_reason }}</p>
        <p class="mb-0">{{ t('Correct your details if needed, then ask again.', 'Rekebisha taarifa zako kama inahitajika, kisha omba tena.') }}</p><FormField name="name" :form="form" :label="t('Full name', 'Jina kamili')" maxlength="120" required /><FormField name="church" :form="form" :label="t('Church', 'Kanisa')" maxlength="190" required /><FormField name="email" type="email" :form="form" :label="t('Email', 'Barua pepe')" />
        <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Ask again', 'Omba tena') }}</button><HelpLine topic="join" :words="t('Shalom, my request to join was not accepted. I need help.', 'Shalom, ombi langu la kujiunga halikukubaliwa. Naomba msaada.')" /></form></div>
</template>

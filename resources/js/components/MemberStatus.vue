<script setup>
import { computed } from 'vue';
import { useForm } from '../store';
import { t } from '../i18n';
/** Suspend, deactivate, activate or delete one member. to = active | suspended | inactive | delete */
const props = defineProps({ member: Object, to: String }); const emit = defineEmits(['close', 'done']);
const form = useForm({ status: props.to, reason: '' }); const n = props.member.name;
const words = computed(() => ({
    suspended: { title: t(`Suspend ${n}?`, `Umsimamishe ${n}?`), text: t('For a time. They are logged out now and cannot log in until you activate them again. All their records stay.', 'Kwa muda. Atatolewa sasa hivi na hataweza kuingia hadi umwashe tena. Kumbukumbu zake zote zinabaki.'), go: t('Suspend', 'Msimamishe') },
    inactive: { title: t(`Deactivate ${n}?`, `Uzime akaunti ya ${n}?`), text: t('For someone who has left KDTC. They are logged out now, cannot log in, and are no longer counted as a member. All their records stay, and you can activate them again.', 'Kwa aliyeondoka KDTC. Atatolewa sasa hivi, hataweza kuingia, na hatahesabiwa tena kama mwanachama hai. Kumbukumbu zake zote zinabaki, na unaweza kumwasha tena.'), go: t('Deactivate', 'Zima akaunti') },
    active: { title: t(`Activate ${n}?`, `Uwashe akaunti ya ${n}?`), text: t('They can log in again with the same phone number and password.', 'Ataweza kuingia tena kwa simu na nenosiri lile lile.'), go: t('Activate', 'Washa akaunti') },
    delete: { title: t(`Delete ${n}?`, `Umfute ${n}?`), text: t('The account goes, with their attendance, classes, certificate and other personal records. Contributions stay in the accounts, without the link to the person. You can put everything back from the bin in All records within 30 days; after that it is gone for good. If the person only left, deactivate instead.', 'Akaunti itaondoka, pamoja na mahudhurio, madarasa, cheti na kumbukumbu zake nyingine. Michango inabaki kwenye hesabu, bila kuunganishwa na mtu huyo. Unaweza kurudisha vyote kutoka kwenye pipa la Kumbukumbu zote ndani ya siku 30; baada ya hapo vinapotea kabisa. Kama ameondoka tu, zima akaunti badala ya kumfuta.'), go: t('Delete', 'Mfute') },
}[props.to]));
const send = async () => { const r = props.to === 'delete' ? await form.send('DELETE', `members/${props.member.id}`) : await form.send('PUT', `members/${props.member.id}/status`); if (r) emit('done'); };
</script>

<template>
    <AppModal :title="words.title" @close="$emit('close')"><form class="d-grid gap-3" @submit.prevent="send"><p class="mb-0">{{ words.text }}</p>
        <FormField v-if="to !== 'active'" name="reason" type="textarea" rows="2" maxlength="300" :form="form" :label="t('Reason', 'Sababu')" :hint="t('Only those who manage members see it.', 'Wanaoiona ni wanaosimamia wanachama tu.')" required />
        <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><div class="d-flex flex-wrap gap-2"><button class="btn" :class="to === 'active' ? 'btn-primary' : 'btn-danger'" :disabled="form.sending">{{ words.go }}</button><button type="button" class="btn btn-outline-primary" @click="$emit('close')">{{ t('Cancel', 'Ghairi') }}</button></div></form></AppModal>
</template>

<script setup>
import { act, ask } from '../store';
import { t } from '../i18n';
/** Edit, deactivate or activate, and delete, for one fund, project, centre or department. The server refuses to delete what is in use. */
const props = defineProps({ kind: String, id: Number, name: String, open: { type: Boolean, default: undefined } });
defineEmits(['edit']);
const flip = async () => { if (!props.open || await ask(t(`Deactivate "${props.name}"? It can no longer be chosen. What was recorded with it stays, and you can activate it again.`, `Uzime "${props.name}"? Hautachaguliwa tena. Yaliyorekodiwa nao yanabaki, na unaweza kuuwasha tena.`))) act('POST', `setup/${props.kind}/${props.id}/switch`, { on: !props.open }); };
const drop = async () => { if (await ask(t(`Delete "${props.name}"? This works only if it was never used. You can put it back within 30 days, in All records.`, `Ufute "${props.name}"? Inawezekana tu kama haujawahi kutumika. Unaweza kuurudisha ndani ya siku 30, kwenye Rekodi zote.`))) act('DELETE', `setup/${props.kind}/${props.id}`); };
</script>

<template>
    <div class="d-flex flex-wrap gap-2"><button class="btn btn-sm btn-outline-primary" @click="$emit('edit')">{{ t('Edit', 'Hariri') }}</button><button v-if="open !== undefined" class="btn btn-sm" :class="open ? 'btn-outline-primary' : 'btn-primary'" @click="flip">{{ open ? t('Deactivate', 'Zima') : t('Activate', 'Washa') }}</button><button class="btn btn-sm btn-outline-danger" @click="drop">{{ t('Delete', 'Futa') }}</button></div>
</template>

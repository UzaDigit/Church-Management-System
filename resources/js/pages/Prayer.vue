<script setup>
import { computed, ref } from 'vue';
import { act, ask, can, store, useForm } from '../store';
import { inside, useDates } from '../dates';
import { date, t } from '../i18n';
import HelpLine from '../components/HelpLine.vue';
const dates = useDates(); const rows = computed(() => store.state.prayers.filter((p) => inside(dates.value, p.date)));
const open = ref(false);
const form = useForm({ body: '', visibility: 'team' });
const send = async () => { if (await form.send('POST', 'prayers')) open.value = false; };
const remove = async (p) => { if (await ask(t('Delete this request?', 'Ufute ombi hili?'))) act('DELETE', `prayers/${p.id}`); };
</script>

<template>
    <div class="d-grid gap-3">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Prayer requests', 'Maombi') }}</h1><button class="btn btn-primary" @click="form.reset(); open = true">{{ t('Ask for prayer', 'Omba kuombewa') }}</button></div>
        <HelpLine boxed topic="prayer" :words="t('Shalom, I would like prayer.', 'Shalom, naomba tuombe pamoja.')" />
        <div class="card"><div class="card-body">
            <DateRange v-if="store.state.prayers.length" v-model="dates" class="mb-2" />
            <div v-for="p in rows" :key="p.id" class="list-row"><div><p class="words mb-1">{{ p.body }}</p><div class="small text-secondary">{{ p.name }} · {{ date(p.date) }} · {{ p.visibility === 'team' ? t('Prayer team only', 'Timu ya Maombi tu') : t('All members', 'Wanachama wote') }}</div></div>
                <div class="d-flex flex-wrap gap-2 align-items-center"><span v-if="p.answered" class="badge b-ok">{{ t('Answered', 'Limejibiwa') }}</span>
                    <button v-if="!p.mine" class="btn btn-sm" :class="p.praying ? 'btn-primary' : 'btn-outline-primary'" :disabled="store.busy" @click="act('POST', `prayers/${p.id}/praying`)">{{ p.praying ? '✓ ' : '' }}{{ t('Praying', 'Naomba') }} · {{ p.count }}</button>
                    <button v-else-if="!p.answered" class="btn btn-sm btn-outline-primary" @click="act('POST', `prayers/${p.id}/answered`)">{{ t('Mark answered', 'Limejibiwa') }}</button>
                    <button v-if="p.mine || can.admin" class="btn btn-sm btn-outline-danger" @click="remove(p)">{{ t('Delete', 'Futa') }}</button></div></div>
            <p v-if="!rows.length" class="text-secondary mb-0">{{ dates.from ? t('Nothing in this period.', 'Hakuna kitu kipindi hiki.') : t('No requests yet.', 'Bado hakuna maombi.') }}</p></div></div>
        <AppModal v-if="open" :title="t('Ask for prayer', 'Omba kuombewa')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send"><FormField name="body" type="textarea" :form="form" :label="t('Your request', 'Ombi lako')" required /><FormField name="visibility" :form="form" :label="t('Who can see it', 'Nani aone')" :options="[{ value: 'team', label: t('Prayer team and administrators only', 'Timu ya Maombi na wasimamizi tu') }, { value: 'all', label: t('All members', 'Wanachama wote') }]" /><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Send', 'Tuma') }}</button></form></AppModal>
    </div>
</template>

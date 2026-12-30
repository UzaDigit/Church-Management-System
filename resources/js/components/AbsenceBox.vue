<script setup>
import { computed, onMounted, ref } from 'vue';
import { request, useForm } from '../store';
import { choices } from '../labels';
import { clock, date, t, tr, weekday } from '../i18n';
/**
 * "I will not attend" in a small window: the reason, a few words, submit. It knows the event (from the calendar) or the class (its next lesson);
 * opened from the home page it asks which of the coming ones.
 */
const props = defineProps({ activity: Object, course: Object }); const emit = defineEmits(['close', 'sent']);
const key = (s) => `${s.type}-${s.id}`;
const form = useForm({ items: props.activity ? [`event-${props.activity.id}`] : [], reason: null, note: '' });
const list = ref(null); const problem = ref('');
const load = async () => { problem.value = ''; try { const { sessions } = await request('GET', 'absences'); if (props.activity) { const said = sessions.find((s) => key(s) === form.data.items[0])?.absence; if (said && !form.data.reason) Object.assign(form.data, { reason: said.reason, note: said.note ?? '' }); return; } list.value = sessions.filter((s) => !s.absence && (props.course ? s.class === props.course.id : s.next)); form.data.items = list.value[0] ? [key(list.value[0])] : []; } catch (e) { problem.value = e.message; } };
// An event of the calendar needs no list; one already told about brings back its reason.
onMounted(() => { if (!props.activity || props.activity.away) load(); });
const when = (s) => { const on = s.on ?? s.starts_on; const time = s.time ?? s.start_time; return s.month_only ? date(on, true) : `${weekday(on)}, ${date(on)}${time ? `, ${clock(time)}` : ''}`; };
const one = computed(() => props.activity ?? list.value?.find((s) => key(s) === form.data.items[0]));
const pick = computed({ get: () => form.data.items[0], set: (v) => { form.data.items = [v]; } });
const send = async () => { if (await form.send('POST', 'absences')) { emit('sent'); emit('close'); } };
</script>

<template>
    <AppModal :title="t('I will not attend', 'Sitahudhuria')" @close="emit('close')">
        <p v-if="problem" class="text-danger mb-0">{{ problem }} <button type="button" class="btn btn-link p-0 align-baseline" @click="load">{{ t('Try again', 'Jaribu tena') }}</button></p>
        <p v-else-if="!activity && !list" class="text-secondary mb-0">{{ t('Loading…', 'Inapakia…') }}</p>
        <p v-else-if="!one" class="mb-0">{{ t('There is nothing coming that you have not told the leaders about.', 'Hakuna linalokuja ambalo hujalitolea taarifa.') }}</p>
        <form v-else class="d-grid gap-3" @submit.prevent="send">
            <div v-if="activity || course"><b>{{ tr(one, 'title') }}</b><div class="small">{{ when(one) }}</div></div>
            <div v-else><label class="form-label" for="away-what">{{ t('What will you miss?', 'Utakosa nini?') }}</label><select id="away-what" v-model="pick" class="form-select"><option v-for="s in list" :key="key(s)" :value="key(s)">{{ tr(s, 'title') }} · {{ date(s.on, s.month_only) }}</option></select></div>
            <p v-if="form.errors.items" class="text-danger mb-0">{{ form.errors.items }}</p>
            <FormField name="reason" :form="form" :label="t('Reason', 'Sababu')" :empty="t('Choose', 'Chagua')" :options="choices('absence')" required />
            <FormField name="note" type="textarea" rows="2" :form="form" :label="form.data.reason === 'other' ? t('Write the reason', 'Andika sababu') : t('More words (optional)', 'Maelezo zaidi (si lazima)')" maxlength="500" :required="form.data.reason === 'other'" />
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending || !form.data.reason">{{ t('Submit', 'Tuma') }}</button>
        </form>
    </AppModal>
</template>

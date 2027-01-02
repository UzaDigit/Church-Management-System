<script setup>
import { computed, getCurrentInstance, ref } from 'vue';
import AbsenceBox from './AbsenceBox.vue';
import MeetingLink from './MeetingLink.vue';
import { act, ask, department, load, store } from '../store';
import { clock, date, t, today, tr, weekday } from '../i18n';
const props = defineProps({ activity: Object, manage: Boolean });
const emit = defineEmits(['edit', 'repeat']);
const editable = !!getCurrentInstance().vnode.props?.onEdit;   // only where the page can open the form
const a = computed(() => props.activity);
// What visitors would miss. An event that shares the topic of another has all of it from there.
const lacks = computed(() => (a.value.is_public && !a.value.topic ? [!a.value.picture && t('no picture', 'haina picha'), !(a.value.about_sw || a.value.about_en) && t('no description', 'haina maelezo'), !a.value.coordinator && t('no coordinator', 'haina mratibu')].filter(Boolean) : []));
const open = ref(false); const away = ref(false);
const ids = ref([]);
const everyone = ref(false);
const listed = computed(() => store.state.people.filter((p) => everyone.value || a.value.going_ids.includes(p.id) || a.value.attended_ids.includes(p.id)));
const showAttendance = () => { everyone.value = false; ids.value = [...a.value.attended_ids]; open.value = true; };
const saveAttendance = async () => { if (await act('POST', `activities/${a.value.id}/attendance`, { ids: ids.value })) open.value = false; };
const remove = async () => { if (await ask(t('Remove this activity?', 'Uondoe shughuli hii?'))) act('DELETE', `activities/${a.value.id}`); };
// Made together as "every week until": this day and the later ones can go at once.
const later = computed(() => (a.value.series ? store.state.activities.filter((x) => x.series === a.value.series && x.starts_on > a.value.starts_on).length : 0));
const removeAll = async () => { if (await ask(t(`Remove this day and the ${later.value} after it?`, `Uondoe siku hii na ${later.value} zinazofuata?`))) act('DELETE', `activities/${a.value.id}?following=1`); };
</script>

<template>
    <div :id="`event-${a.id}`" class="list-row">
        <div>
            <b>{{ tr(a, 'title') }}</b>
            <div class="small text-secondary">{{ a.month_only ? '' : weekday(a.starts_on) }} {{ date(a.starts_on, a.month_only) }}<template v-if="a.ends_on"> – {{ date(a.ends_on) }}</template><template v-if="a.start_time">, {{ clock(a.start_time) }}</template><template v-if="a.department_id"> · {{ tr(department(a.department_id)) }}</template></div>
            <div class="small words">{{ tr(a, 'details') }}</div>
            <div v-if="manage && a.can_manage" class="small"><span class="badge" :class="a.is_public || a.weekly ? 'b-ok' : 'b-plain'">{{ a.is_public || a.weekly ? t('On the public page', 'Kwenye ukurasa wa umma') : t('Members only', 'Wanachama tu') }}</span> <span v-if="lacks.length" class="text-secondary">{{ lacks.join(' · ') }}</span></div>
            <MeetingLink v-if="a.meeting" :meeting="a.meeting" class="mt-1" @due="load" />
            <div v-if="a.upcoming && a.going_count" class="small text-secondary">{{ a.going_count }} {{ t('attending', 'watahudhuria') }}</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button v-if="a.upcoming && !manage" class="btn btn-sm" :class="a.going ? 'btn-primary' : 'btn-outline-primary'" :disabled="store.busy" @click="act('POST', `activities/${a.id}/going`, { going: !a.going })">{{ a.going ? '✓ ' : '' }}{{ t('I will attend', 'Nitahudhuria') }}</button>
            <button v-if="a.upcoming && !a.going && !manage" type="button" class="btn btn-sm" :class="a.away ? 'btn-gold' : 'btn-outline-primary'" @click="away = true">{{ a.away ? '✓ ' : '' }}{{ t('I will not attend', 'Sitahudhuria') }}</button>
            <span v-if="!a.upcoming && a.attended" class="badge b-ok align-self-center">{{ t('You attended', 'Ulihudhuria') }}</span>
            <RouterLink v-if="a.album" class="btn btn-sm btn-outline-primary" :to="{ name: 'gallery', params: { id: a.album } }">{{ t('See the pictures', 'Ona picha') }}</RouterLink><RouterLink v-else-if="a.can_manage && !a.month_only && a.starts_on <= today()" class="btn btn-sm btn-outline-primary" :to="{ name: 'gallery', query: { event: a.id } }">{{ t('Add pictures', 'Weka picha') }}</RouterLink>
            <template v-if="a.can_manage">
                <button v-if="!a.month_only" class="btn btn-sm btn-outline-primary" @click="showAttendance">{{ t('Attendance', 'Mahudhurio') }}</button>
                <button v-if="editable" class="btn btn-sm btn-outline-primary" @click="emit('edit')">{{ t('Edit', 'Hariri') }}</button>
                <button v-if="editable && !a.month_only" class="btn btn-sm btn-outline-primary" @click="emit('repeat')">{{ t('Repeat on another day', 'Rudia siku nyingine') }}</button>
                <button class="btn btn-sm btn-outline-danger" @click="remove">{{ t('Remove', 'Ondoa') }}</button>
                <button v-if="later" class="btn btn-sm btn-outline-danger" @click="removeAll">{{ t('Remove this and later ones', 'Ondoa hii na zinazofuata') }}</button>
            </template>
        </div>
        <AbsenceBox v-if="away" :activity="a" @close="away = false" />
        <AppModal v-if="open" :title="t('Attendance', 'Mahudhurio') + ': ' + tr(a, 'title')" @close="open = false">
            <form @submit.prevent="saveAttendance">
                <p class="text-secondary">{{ date(a.starts_on) }} · {{ ids.length }} {{ t('marked', 'wamewekwa alama') }}</p>
                <p v-if="!listed.length" class="mb-2">{{ t('Nobody has put their name down.', 'Hakuna aliyejiandikisha.') }}</p><div v-for="p in listed" :key="p.id" class="form-check py-1">
                    <input :id="'p' + p.id" v-model="ids" type="checkbox" class="form-check-input" :value="p.id">
                    <label :for="'p' + p.id" class="form-check-label">{{ p.name }} <span v-if="a.going_ids.includes(p.id)" class="badge b-plain">{{ t('said yes', 'alithibitisha') }}</span></label>
                </div>
                <button v-if="!everyone" type="button" class="btn btn-link p-0 d-block mt-2" @click="everyone = true">{{ t('Someone else came: show all members', 'Kuna mwingine alikuja: onyesha wanachama wote') }}</button>
                <button class="btn btn-primary mt-3" :disabled="store.busy">{{ t('Save', 'Hifadhi') }}</button>
            </form>
        </AppModal>
    </div>
</template>

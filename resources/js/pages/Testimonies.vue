<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import DeclineBox from '../components/DeclineBox.vue';
import ShortText from '../components/ShortText.vue';
import PhotoPicker from '../components/PhotoPicker.vue';
import { act, ask, can, me, store, useForm } from '../store';
import { NAME_DISPLAY, options, word, choices } from '../labels';
import { inside, useDates } from '../dates';
import { date, t } from '../i18n';
const route = useRoute();
const open = ref(false); const declining = ref(null);
const blank = { id: null, title: '', body: '', category: choices('testimonies')[0]?.value, name_display: 'first', public_consent: true, show_photo: false };
const form = useForm(blank);
const edit = (x) => { form.reset(x ? Object.fromEntries(Object.keys(blank).map((k) => [k, x[k]])) : blank); open.value = true; };
const limit = computed(() => store.state.public.testimony_words); const words = computed(() => (form.data.body ?? '').split(/\s+/).filter(Boolean).length);
const fits = computed(() => words.value >= limit.value.min && words.value <= limit.value.max);
const send = async () => { if (await (form.data.id ? form.send('PUT', `testimonies/${form.data.id}`) : form.send('POST', 'testimonies'))) open.value = false; };
const remove = async (x) => { if (await ask(t('Delete this testimony?', 'Ufute ushuhuda huu?'))) act('DELETE', `testimonies/${x.id}`); };
const dates = useDates(); const inTime = (x) => inside(dates.value, x.date);
const groups = computed(() => [
    { key: 'wait', title: t('Waiting for your approval', 'Zinasubiri idhini yako'), rows: can.value.testimonies ? store.state.testimonies.filter((x) => x.status === 'pending') : [] },
    { key: 'mine', title: t('Yours', 'Zako'), rows: store.state.testimonies.filter((x) => x.mine && inTime(x)) },
    { key: 'all', title: t('From the community', 'Kutoka kwa wanachama'), rows: store.state.testimonies.filter((x) => x.status === 'approved' && inTime(x)) }].filter((g) => g.rows.length));
onMounted(() => { if (route.query.new) edit(); });
</script>

<template>
    <div class="d-grid gap-4">
        <div class="d-flex flex-wrap justify-content-between gap-2"><h1>{{ t('Testimonies', 'Shuhuda') }}</h1><div class="d-flex flex-wrap gap-2"><RouterLink v-if="can.testimonies" class="btn btn-outline-primary" to="/?mfano=1#testimonies">{{ t('See an example', 'Ona mfano') }}</RouterLink><button class="btn btn-primary" @click="edit()">{{ t('Share a testimony', 'Toa ushuhuda') }}</button></div></div>
        <DateRange v-if="store.state.testimonies.length" v-model="dates" /><p v-if="!groups.length" class="text-secondary">{{ dates.from ? t('Nothing in this period.', 'Hakuna kitu kipindi hiki.') : t('No testimonies yet. Be the first to share.', 'Bado hakuna shuhuda. Uwe wa kwanza kushuhudia.') }}</p>
        <div v-for="g in groups" :key="g.key" class="card"><div class="card-body"><h2 class="card-title mb-3">{{ g.title }}</h2>
            <div v-for="x in g.rows" :key="x.id" class="list-row">
                <Avatar v-if="x.photo" :src="x.photo" :name="x.name" :size="64" class="flex-grow-0" style="flex-basis: 64px" />
                <div class="flex-fill" style="flex-basis: 200px"><b class="fs-5">{{ x.title }}</b> <span class="badge b-plain">{{ word('testimonies', x.category) }}</span><ShortText class="my-1" :text="x.body" :lines="4" :about="x.title" /><div class="small text-secondary">{{ x.name ?? t('A KDTC member', 'Mwana-KDTC') }} · {{ date(x.date) }}<template v-if="x.public_consent !== undefined"> · {{ x.public_consent ? t('May be public', 'Unaweza kuonekana kwa umma') : t('Members only', 'Wanachama tu') }}</template></div><div v-if="x.mine && x.status === 'rejected' && x.declined_reason" class="text-danger">{{ t('Reason: ', 'Sababu: ') }}{{ x.declined_reason }}. {{ t('Edit it and send it again.', 'Uhariri kisha uutume tena.') }}</div></div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <template v-if="g.key === 'wait'"><button class="btn btn-sm btn-primary" :disabled="store.busy" @click="act('POST', `testimonies/${x.id}/approve`)">{{ t('Approve', 'Kubali') }}</button><button class="btn btn-sm btn-outline-danger" :disabled="store.busy" @click="declining = x">{{ t('Decline', 'Kataa') }}</button></template>
                    <template v-else-if="g.key === 'mine'"><StatusBadge :status="x.status" /><span v-if="x.status === 'approved' && x.photo_waiting" class="badge b-wait">{{ t('Photo waiting for approval', 'Picha inasubiri idhini') }}</span><button v-if="me.photo && x.name_display !== 'anonymous'" class="btn btn-sm" :class="x.show_photo ? 'btn-outline-primary' : 'btn-primary'" :disabled="store.busy" @click="act('POST', `testimonies/${x.id}/show-photo`, { show: !x.show_photo })">{{ x.show_photo ? t('Hide my photo', 'Ficha picha yangu') : t('Show my photo', 'Onyesha picha yangu') }}</button><button class="btn btn-sm btn-outline-primary" @click="edit(x)">{{ t('Edit', 'Hariri') }}</button><button class="btn btn-sm btn-outline-danger" @click="remove(x)">{{ t('Delete', 'Futa') }}</button></template>
                    <template v-else><button class="btn btn-sm" :class="x.amened ? 'btn-primary' : 'btn-outline-primary'" :disabled="store.busy" @click="act('POST', `testimonies/${x.id}/amen`)">{{ x.amened ? '✓ ' : '' }}Amina · {{ x.amens }}</button><button v-if="can.testimonies && x.photo_waiting" class="btn btn-sm btn-primary" @click="act('POST', `testimonies/${x.id}/photo`)">{{ t('Approve photo', 'Kubali picha') }}</button><button v-if="can.testimonies && x.public_consent" class="btn btn-sm btn-outline-primary" @click="act('POST', `testimonies/${x.id}/publish`, { show: !x.on_public_page })">{{ x.on_public_page ? t('Take off public page', 'Ondoa kwa umma') : t('Show on public page', 'Weka kwa umma') }}</button></template>
                </div>
            </div></div></div>
        <DeclineBox v-if="declining" :url="`testimonies/${declining.id}/reject`" @close="declining = null" />
        <AppModal v-if="open" :title="form.data.id ? t('Edit testimony', 'Hariri ushuhuda') : t('Share a testimony', 'Toa ushuhuda')" @close="open = false"><form class="d-grid gap-3" @submit.prevent="send">
            <FormField name="title" :form="form" :label="t('Title', 'Kichwa')" maxlength="60" required /><div><FormField name="body" type="textarea" rows="7" :form="form" :label="t('What has God done?', 'Mungu amekutendea nini?')" maxlength="3000" required /><div class="count" :class="{ over: words > limit.max, ok: fits }" aria-live="polite"><i :style="{ width: Math.min(100, (words / limit.max) * 100) + '%' }"></i><span>{{ words > limit.max ? t(`${words - limit.max} words too many`, `Umezidi maneno ${words - limit.max}`) : words < limit.min ? t(`${limit.min - words} more words needed`, `Ongeza maneno ${limit.min - words}`) : t('Good length', 'Urefu unafaa') }}</span><b>{{ words }} / {{ limit.max }}</b></div></div>
            <div class="row g-3"><div class="col-sm-6"><FormField name="category" :form="form" :label="t('About', 'Kuhusu')" :options="choices('testimonies', form.data.category)" /></div><div class="col-sm-6"><FormField name="name_display" :form="form" :label="t('Show my name as', 'Onyesha jina langu')" :options="options(NAME_DISPLAY)" /></div></div>
            <template v-if="form.data.name_display !== 'anonymous'"><FormField name="show_photo" type="checkbox" :form="form" :label="t('Show my photo with this testimony', 'Onyesha picha yangu pamoja na ushuhuda huu')" />
                <div v-if="form.data.show_photo" class="ps-4"><PhotoPicker /><p v-if="!me.photo" class="small text-secondary mb-0 mt-1">{{ t('Choose a photo, or your testimony appears without one.', 'Chagua picha, la sivyo ushuhuda utaonekana bila picha.') }}</p></div></template>
            <FormField name="public_consent" type="checkbox" :form="form" :label="t('KDTC may show this on the public page. Untick to share with members only.', 'KDTC inaweza kuuonyesha kwenye ukurasa wa umma. Ondoa alama kama ni kwa wanachama tu.')" />
            <p class="text-secondary small mb-0">{{ t('An administrator reads it before it appears.', 'Msimamizi ataisoma kabla haijaonekana.') }}</p><p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p>
            <button class="btn btn-primary" :disabled="form.sending || !fits">{{ t('Send', 'Tuma') }}</button>
        </form></AppModal>
    </div>
</template>

<style scoped>
.count { position: relative; display: flex; justify-content: space-between; gap: 1rem; padding-top: .6rem; font-size: .95rem; color: var(--t-dim); } .count i { position: absolute; left: 0; top: .25rem; height: 4px; border-radius: 4px; background: var(--k-gold); transition: width .15s; } .count.ok { color: var(--t-good); } .count.ok i { background: var(--k-act); } .count.over { color: var(--t-bad); } .count.over i { background: var(--t-bad); }
</style>

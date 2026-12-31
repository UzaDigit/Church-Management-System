<script setup>
import { ref, watch } from 'vue';
import { act, ask, me, store, usePage } from '../store';
import { date, t, tr } from '../i18n';
import SignInput from './SignInput.vue';
/** Signing a report with a finger or a pen before it is downloaded (App\Services\Papers). query says which report it is; the server works out its figures again and puts the signature under them. */
const props = defineProps({ kind: String, query: String }); const people = defineModel({ type: Array, default: () => [] }); const emit = defineEmits(['changed']);
const url = (more = '') => `papers/${props.kind}${more}?${props.query}`;
const page = usePage(() => props.query !== null && url(), { signed: [], fallen: [], others: [], places: [], can: true });
let wait; watch(() => props.query, () => { open.value = false; sent.value = []; clearTimeout(wait); wait = setTimeout(page.reload, 300); }); watch(() => page.data, (d) => { people.value = d.signed; });
const open = ref(false); const place = ref(me.value.can.admin ? 'approved' : 'prepared'); const pad = ref(null); const agree = ref(false); const problem = ref(''); const busy = ref(false);
// The server says what this person may sign as; one choice needs no question.
watch(() => page.data, (d) => { if (!d.places.some((p) => p.key === place.value)) place.value = d.places[0]?.key; });
const start = () => { problem.value = ''; agree.value = false; open.value = true; };
const sign = async () => {
    const mark = pad.value.value(); problem.value = '';
    if (!mark) { problem.value = t('Sign in the box first.', 'Saini kwanza ndani ya kisanduku.'); return; }
    if (!agree.value) { problem.value = t('Tick that you have read the report.', 'Weka tiki kuwa umeisoma ripoti.'); return; }
    busy.value = true; if (await act('POST', url(), { ...mark, place: place.value, agree: true })) { open.value = false; await page.reload(); emit('changed'); } busy.value = false;
};
const off = async () => { if (await ask(t('Take your signature off this report?', 'Uondoe saini yako kwenye ripoti hii?')) && await act('DELETE', url())) { await page.reload(); emit('changed'); } };
const whom = ref(''); const send = async () => { if (await act('POST', url('/ask'), { user_id: whom.value })) { store.toast = ''; sent.value.push(page.data.others.find((u) => u.id === whom.value)?.name); whom.value = ''; } };
// Who was asked just now. The box is always inside a window, so Exit closes that window.
const sent = ref([]); const mine = () => page.data.signed.some((s) => s.user_id === me.value.id);
</script>

<template>
    <section v-if="page.data.can || page.data.signed.length" class="box"><h3>{{ t('Signatures', 'Saini') }}</h3><p v-if="page.problem" class="text-danger mb-0">{{ page.problem }}</p>
        <div v-for="s in page.data.signed" :key="s.id" class="one"><img :src="s.image" :alt="t('Signature of ', 'Saini ya ') + s.name"><div><b>{{ s.name }}</b><small>{{ tr(s, 'role') }} · {{ date(s.signed) }}</small></div><button v-if="s.user_id === me.id" type="button" class="btn btn-link btn-sm text-danger p-1" @click="off">{{ t('Remove', 'Ondoa') }}</button></div>
        <p v-if="page.data.fallen.length" class="note">{{ t(`The figures changed after ${page.data.fallen.join(', ')} signed, so that signature no longer stands. Sign again.`, `Takwimu zimebadilika baada ya ${page.data.fallen.join(', ')} kusaini, hivyo saini hiyo imeondoka. Saini tena.`) }}</p>
        <template v-if="page.ready && page.data.can"><button v-if="!open && !mine()" type="button" class="btn btn-gold" @click="start">{{ kind === 'receipt' ? t('Sign this receipt', 'Saini risiti hii') : t('Sign this report', 'Saini ripoti hii') }}</button>
            <div v-if="open" class="d-grid gap-3"><div v-if="page.data.places.length > 1"><label class="form-label" for="sb-p">{{ t('You sign as', 'Unasaini kama') }}</label><select id="sb-p" v-model="place" class="form-select"><option v-for="p in page.data.places" :key="p.key" :value="p.key">{{ t(p.en, p.sw) }}</option></select></div><p v-else class="mb-0">{{ t('You sign as', 'Unasaini kama') }}: <b>{{ page.data.places.map((p) => t(p.en, p.sw)).join() }}</b></p><SignInput ref="pad" :plain="place === 'member'" /><div class="form-check"><input id="sb-ok" v-model="agree" type="checkbox" class="form-check-input"><label for="sb-ok" class="form-check-label">{{ kind === 'receipt' ? t('I confirm that KDTC received this money.', 'Ninathibitisha kuwa KDTC imepokea fedha hizi.') : t('I have read this report and I agree with it.', 'Nimeisoma ripoti hii na ninakubaliana nayo.') }}</label></div><p v-if="problem" class="text-danger mb-0" role="alert">{{ problem }}</p><div class="d-flex gap-2"><button type="button" class="btn btn-primary" :disabled="busy" @click="sign">{{ t('Put my signature', 'Weka saini yangu') }}</button><button type="button" class="btn btn-outline-primary" @click="open = false">{{ t('Cancel', 'Ghairi') }}</button></div></div>
            <p v-if="sent.length" class="done" role="status">{{ t(`Sent to ${sent.join(', ')}. They get a notice to sign.`, `Imetumwa kwa ${sent.join(', ')}. Atapata taarifa ya kusaini.`) }}</p>
            <div v-if="!open && page.data.others.length" class="ask"><select v-model="whom" class="form-select" :aria-label="t('Ask another person to sign', 'Omba mwingine asaini')"><option value="">{{ t('Ask another person to sign', 'Omba mwingine asaini') }}</option><option v-for="u in page.data.others" :key="u.id" :value="u.id">{{ u.name }}</option></select><button v-if="whom" type="button" class="btn btn-outline-primary" @click="send">{{ t('Send', 'Tuma') }}</button></div>
            <button v-if="!open && (sent.length || mine())" type="button" class="btn" :class="sent.length ? 'btn-primary' : 'btn-outline-primary'" data-bs-dismiss="modal">{{ t('Exit', 'Funga') }}</button></template></section>
</template>

<style scoped>
.box { display: grid; gap: .8rem; grid-template-columns: minmax(0, 1fr); padding: 1rem; border: 1px solid var(--c-line); border-radius: .8rem; background: var(--c-soft); } h3 { font-size: 1.1rem; margin: 0; } .one { display: flex; align-items: center; gap: .8rem; line-height: 1.25; } .one img { flex: none; width: 96px; height: 52px; object-fit: contain; padding: 4px; background: #fff; border-radius: .4rem; } .one div { flex: 1; min-width: 0; } small { display: block; color: var(--t-dim); }
.note { margin: 0; padding: .6rem .8rem; border-radius: .5rem; background: var(--c-note); } .done { margin: 0; font-weight: 600; color: var(--t-act); } .ask { display: flex; gap: .5rem; } .ask select { flex: 1; min-width: 0; }
</style>

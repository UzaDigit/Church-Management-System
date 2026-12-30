<script setup>
import { computed, ref } from 'vue';
import { act, me, store } from '../store';
import { date, t, tr } from '../i18n';
import Icon from './Icon.vue';
/** Who must sign the KDTC report, who has, and a notification for those who have not. Until all have, sharing stays closed. */
const props = defineProps({ d: Object, period: Object, title: String, sharing: Boolean });
const emit = defineEmits(['changed', 'complete', 'exit']);
const people = computed(() => store.state.members.filter((u) => u.status === 'active').sort((a, b) => a.name.localeCompare(b.name)));
const phone = (id) => store.state.members.find((u) => u.id === id)?.phone;
const ROLES = () => [t('Prepared by', 'Imeandaliwa na'), t('Approved by', 'Imeidhinishwa na')];
const list = ref(props.d.signatures.map((s) => ({ user_id: s.user_id, role: tr(s, 'role'), signed: !!s.signed }))); if (!list.value.length) list.value = [{ user_id: null, role: ROLES()[0] }, { user_id: me.value.id, role: ROLES()[1] }];
const choosing = ref(!props.d.signatures.length);
const waiting = computed(() => props.d.signatures.filter((s) => !s.signed)); const mine = computed(() => waiting.value.find((s) => s.user_id === me.value.id));
const save = async () => { if (await act('PUT', 'kdtc-report/signatures', { ...props.period, people: list.value.map(({ user_id, role }) => ({ user_id, role })) })) { choosing.value = false; emit('changed'); } };
const remind = async (s) => { if (await act('POST', 'kdtc-report/signatures/remind', { ...props.period, signature_id: s?.id ?? null })) emit('changed'); };
const wa = (s) => `https://wa.me/${phone(s.user_id).replace(/\D/g, '')}?text=${encodeURIComponent(t(`Shalom ${s.name}, the KDTC ${props.title} is waiting for your signature. Read and sign it here: ${location.origin}/app/sign-reports`, `Shalom ${s.name}, ${props.title} ya KDTC inasubiri saini yako. Isome na kuisaini hapa: ${location.origin}/app/sign-reports`))}`;
</script>

<template>
    <div class="card" :class="{ stop: sharing }"><div class="card-body d-grid gap-3">
        <div v-if="sharing"><h2 class="h4 mb-1">{{ t('This report cannot be shared yet', 'Ripoti hii haiwezi kushirikishwa bado') }}</h2><p class="mb-0">{{ !d.signatures.length ? t('Choose who must sign it first.', 'Chagua kwanza wanaotakiwa kuisaini.') : !d.completed_on ? t('It must be completed before it can be signed.', 'Lazima ikamilishwe kabla ya kusainiwa.') : t('Not everyone has signed: ', 'Bado hawajasaini: ') + waiting.map((s) => s.name).join(', ') + '.' }}</p></div>
        <div v-else><h2 class="h4 mb-1">{{ t('Signatures', 'Saini') }}</h2><p class="text-secondary mb-0">{{ t('Each person signs on their own phone or computer, from their own account. When all have signed, the report can be shared.', 'Kila mtu anasaini kwenye simu au kompyuta yake, kwa akaunti yake. Wote wakishasaini, ripoti inaweza kushirikishwa.') }}</p></div>
        <div v-if="d.signatures.length && !d.completed_on" class="note"><span>{{ d.figures.finished ? t('Complete the report so that its figures stay as they are. Then signing opens.', 'Kamilisha ripoti ili takwimu zake zisibadilike. Kisha kusaini kutafunguka.') : t(`This period ends on ${date(d.figures.to)}. After that you complete the report, and signing opens.`, `Kipindi hiki kinaisha ${date(d.figures.to)}. Baada ya hapo utakamilisha ripoti, na kusaini kutafunguka.`) }}</span><button v-if="d.figures.finished" class="btn btn-sm btn-primary" @click="emit('complete')">{{ t('Complete', 'Kamilisha') }}</button></div>

        <form v-if="choosing" class="d-grid gap-3" @submit.prevent="save"><div v-for="(p, i) in list" :key="i" class="row g-2 align-items-end"><div class="col-sm-6"><label class="form-label" :for="`sg-u${i}`">{{ t('Person', 'Mtu') }}</label><select :id="`sg-u${i}`" v-model="p.user_id" class="form-select" required :disabled="p.signed"><option :value="null" disabled>{{ t('Choose', 'Chagua') }}</option><option v-for="u in people" :key="u.id" :value="u.id" :disabled="list.some((x) => x !== p && x.user_id === u.id)">{{ u.name }}</option></select></div>
                <div class="col-8 col-sm-4"><label class="form-label" :for="`sg-r${i}`">{{ t('Signs as', 'Anasaini kama') }}</label><input :id="`sg-r${i}`" v-model="p.role" class="form-control" list="sg-roles" maxlength="80" required :disabled="p.signed"></div><div class="col-4 col-sm-2"><button v-if="list.length > 1 && !p.signed" type="button" class="btn btn-outline-danger w-100" @click="list.splice(i, 1)">{{ t('Remove', 'Ondoa') }}</button></div></div>
            <datalist id="sg-roles"><option v-for="r in [...ROLES(), t('Treasurer', 'Mhazini'), t('Secretary', 'Katibu'), t('Chairperson', 'Mwenyekiti')]" :key="r" :value="r"></option></datalist>
            <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="store.busy">{{ t('Save who signs', 'Hifadhi wanaosaini') }}</button><button v-if="list.length < 6" type="button" class="btn btn-outline-primary" @click="list.push({ user_id: null, role: '' })">{{ t('Add a person', 'Ongeza mtu') }}</button><button v-if="d.signatures.length" type="button" class="btn btn-link" @click="choosing = false">{{ t('Cancel', 'Ghairi') }}</button></div></form>

        <div v-else><div v-for="s in d.signatures" :key="s.id" class="list-row"><div class="d-flex align-items-center gap-3"><div class="ink"><img v-if="s.image" :src="s.image" :alt="t('Signature of ', 'Saini ya ') + s.name"></div><div><b>{{ s.name }}</b><div class="small text-secondary">{{ tr(s, 'role') }}</div><span class="badge" :class="s.signed ? 'b-ok' : 'b-wait'">{{ s.signed ? t('Signed ', 'Amesaini ') + date(s.signed) : t('Has not signed', 'Bado hajasaini') }}</span><span v-if="!s.signed && s.asked" class="small text-secondary"> {{ t('told ', 'ametaarifiwa ') + date(s.asked) }}</span></div></div>
                <div v-if="!s.signed && d.completed_on" class="d-flex flex-wrap gap-2"><RouterLink v-if="s.user_id === me.id" class="btn btn-sm btn-gold" to="/app/sign-reports">{{ t('Sign now', 'Saini sasa') }}</RouterLink><template v-else><button class="btn btn-sm btn-primary" :disabled="store.busy" @click="remind(s)">{{ t('Send notification', 'Mtumie taarifa') }}</button><a v-if="phone(s.user_id)" class="btn btn-sm btn-primary wa" :href="wa(s)" target="_blank" rel="noopener"><Icon name="whatsapp" :size="17" /> WhatsApp</a></template></div></div>
            <div class="d-flex flex-wrap gap-2 mt-3"><button type="button" class="btn btn-sm btn-primary" @click="emit('exit')">{{ t('Exit', 'Funga') }}</button><button type="button" class="btn btn-sm btn-outline-primary" @click="choosing = true">{{ t('Change who signs', 'Badili wanaosaini') }}</button></div></div>
    </div></div>
</template>

<style scoped>.stop { border-top: 5px solid var(--k-gold); } .note { display: flex; flex-wrap: wrap; gap: .8rem; align-items: center; justify-content: space-between; background: var(--c-note); color: var(--t-warn); border-radius: .5rem; padding: .8rem 1rem; } .ink { flex: none; width: 104px; height: 56px; display: grid; place-items: center; background: #fff; border: 1px dashed #a9b8b2; border-radius: .4rem; } .ink img { max-width: 96px; max-height: 50px; } .wa { background: #0f7a45; border-color: #0f7a45; } .wa .icon { margin-right: .35rem; }</style>

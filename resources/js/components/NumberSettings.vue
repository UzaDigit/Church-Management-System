<script setup>
import { watch } from 'vue';
import { say, useForm, usePage } from '../store';
import { t } from '../i18n';
/** The administrator chooses which numbers visitors see. The counts themselves cannot be typed in. */
const page = usePage('settings/numbers', { rows: [], setting: {} });
const form = useForm({ min: 1, hidden: [], before: {} });
const fresh = () => { const s = page.data.setting; form.reset({ min: s.min, hidden: [...s.hidden], before: { ...s.before } }); };
watch(() => page.ready, (ready) => ready && fresh(), { immediate: true });
const total = (r) => r.count + (Number(form.data.before[r.key]) || 0);
const state = (r) => (form.data.hidden.includes(r.key) ? t('hidden', 'imefichwa') : total(r) < Math.max(1, form.data.min) ? t('hidden, still small', 'haionekani, bado ndogo') : t('visitors see ', 'wageni wanaona ') + total(r).toLocaleString('en-US'));
const save = async () => { form.data.before = Object.fromEntries(Object.entries(form.data.before).filter(([, v]) => v !== '' && v !== null)); if (await form.send('PUT', 'settings/numbers')) { await page.reload(); fresh(); } };
/** A switch is saved at once; what was typed below waits for the button. */
const one = useForm({ min: 1, hidden: [], before: {} });
const flip = async (r) => {
    const s = page.data.setting; const was = s.hidden.includes(r.key); const hidden = was ? s.hidden.filter((x) => x !== r.key) : [...s.hidden, r.key];
    one.reset({ min: s.min, hidden, before: { ...s.before } }); form.data.hidden = hidden;
    if (await one.send('PUT', 'settings/numbers')) { s.hidden = hidden; say(was ? t('Visitors see it now', 'Sasa wageni wanaiona') : t('Hidden from visitors', 'Imefichwa kwa wageni')); } else form.data.hidden = [...s.hidden];
};
</script>

<template>
    <div id="numbers" class="card"><div class="card-body"><h2 class="card-title mb-1">{{ t('A family that is growing: the numbers shown', 'Familia inayokua: namba zinazoonekana') }}</h2><p class="small text-secondary">{{ t('Turn a number on or off to show or hide it on the landing page. It changes at once. The system counts them by itself. Certificates follow the last certificate number, so paper ones of that year are already in. If KDTC had members or certificates of earlier years, write the true number and it is added. Lower it as those people register here, so nobody is counted twice.', 'Washa au zima namba ili ionekane au ifichwe kwenye ukurasa wa mwanzo. Inabadilika hapohapo. Mfumo unazihesabu wenyewe. Vyeti vinafuata namba ya mwisho ya cheti, hivyo vya karatasi vya mwaka huo vimo tayari. Kama KDTC ilikuwa na wanachama, au vyeti vya miaka ya nyuma, andika idadi ya kweli nayo itajumlishwa. Ipunguze kadiri wanavyojisajili hapa, ili mtu asihesabiwe mara mbili.') }}</p>
        <p v-if="page.problem" class="text-danger">{{ page.problem }}</p>
        <form v-if="page.ready" class="d-grid gap-3" @submit.prevent="save">
            <div><div v-for="r in page.data.rows" :key="r.key" class="list-row"><div class="form-check form-switch"><input :id="`n-${r.key}`" type="checkbox" role="switch" class="form-check-input" :checked="!form.data.hidden.includes(r.key)" :disabled="one.sending" @change="flip(r)"><label :for="`n-${r.key}`" class="form-check-label ps-2"><b>{{ t(r.en, r.sw) }}</b><span class="d-block small text-secondary">{{ t('counted ', 'zilizohesabiwa ') + r.count.toLocaleString('en-US') }} · {{ state(r) }}</span></label></div>
                <label v-if="r.before" class="small">{{ t('Before the system', 'Kabla ya mfumo') }}<input v-model="form.data.before[r.key]" type="number" min="0" inputmode="numeric" class="form-control form-control-sm" placeholder="0" style="width: 110px"></label></div></div>
            <FormField name="min" type="number" min="1" :form="form" :label="t('Hide a number until it reaches', 'Ficha namba hadi ifike')" :hint="t('For example 10, so that visitors do not see very small numbers.', 'Kwa mfano 10, ili wageni wasione namba ndogo sana.')" required />
            <p v-if="form.problem" class="text-danger mb-0">{{ form.problem }}</p><button class="btn btn-primary" :disabled="form.sending">{{ t('Save', 'Hifadhi') }}</button></form></div></div>
</template>

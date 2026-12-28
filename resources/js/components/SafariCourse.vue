<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import Icon from './Icon.vue';
import HelpLine from './HelpLine.vue';
import FormField from './FormField.vue';
import { answerTo, course, isHard, STOPS } from '../safari';
import { api, can, me, request, say, useForm } from '../store';
import { locale, t, today } from '../i18n';
import { options, REGIONS, TIMES } from '../labels';
/** The short journey, one stop at a time. What is written or chosen here stays on this phone, until they send something to KDTC or say they prayed; that the last stop was reached is counted. */
const c = ref(course()); const shown = ref(false);
onMounted(async () => { try { c.value = course(await request('GET', 'public/safari')); } catch { /* the original words */ } shown.value = true; });
const raw = (pair) => t(pair[0], pair[1]); const x = (pair) => raw(pair).replaceAll('**', '');
const bits = (text) => text.split('**').map((s, i) => ({ s, b: i % 2 === 1 }));
const KEY = `kdtc-safari-${me.value?.id ?? 'guest'}`; const blank = { at: 0, way: null, picks: {}, line: '', done: false, counted: false };
const saved = (() => { try { return { ...blank, ...JSON.parse(localStorage.getItem(KEY) ?? '{}') }; } catch { return { ...blank }; } })();
const state = ref(saved); const keep = () => { try { localStorage.setItem(KEY, JSON.stringify(state.value)); } catch { /* a private window: it is only not remembered */ } };
const known = computed(() => { const a = me.value?.about; return a?.saved === 'yes' ? 'saved' : a?.saved === 'no' ? (a.saved_ready === 'talk' ? 'unsure' : 'not_saved') : null; });
const way = computed(() => known.value ?? state.value.way ?? 'unknown');
const stop = computed(() => c.value.stops[state.value.at - 1]); const picked = computed(() => state.value.picks[state.value.at]); const ready = computed(() => stop.value?.kind === 'end' || picked.value !== undefined);
const top = ref(null); const back = ref(null); const line = ref(state.value.line);
const go = async (n) => { state.value.at = n; closing.value = null; asking.value = false; reply.value = null; line.value = n === 2 ? state.value.line : ''; if (n === STOPS.length && way.value !== 'unknown') count(way.value === 'saved'); keep(); await nextTick(); top.value?.scrollIntoView({ block: 'start', behavior: 'smooth' }); top.value?.querySelector('h1, h2')?.focus({ preventScroll: true }); };
const pick = async (v) => { state.value.picks[state.value.at] = v; if (stop.value.kind === 'line') state.value.line = v ? line.value.trim() : ''; keep(); await nextTick(); back.value?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); };
const again = () => { state.value = { ...blank, way: state.value.way, counted: !me.value && state.value.counted }; line.value = ''; go(1); };

// Questions
const asking = ref(false); const q = ref(''); const reply = ref(null); const form = useForm({ question: '', stop: null }); const sent = ref(false);
const answer = (a) => { reply.value = { q: x(a.q), pair: a }; sent.value = false; };
const ask = () => { const w = q.value.trim(); if (!w) return; sent.value = false; reply.value = isHard(w) ? { q: w, hard: true } : { q: w, pair: answerTo(w, c.value.answers) }; };
const send = async () => { form.data.question = reply.value.q; form.data.stop = state.value.at || null; if (await form.send('POST', 'safari/question')) { sent.value = true; q.value = ''; } };

// The end
const count = (was) => { if (state.value.counted) return; state.value.counted = true; keep(); request('POST', 'public/safari/finished', { was_saved: was }).catch(() => { state.value.counted = false; keep(); }); };
const info = useForm({ name: '', phone: '', region: null, call_time: 'any', note: '', agree: false }); const given = ref(false);
const give = async () => { if (await info.send('POST', 'public/safari/yes')) { given.value = true; await nextTick(); back.value?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } };
const seeks = computed(() => way.value !== 'saved');
const closing = ref(null); const prayer = ref(null); const busy = ref(false);
const ends = computed(() => {
    const yes = ['yes', '🙏', t('Yes, I would like to be saved', 'Ndiyo, ningependa kuokoka')]; const thank = ['thank', '🙌', t('Reaffirm and thank God', 'Thibitisha upya na umshukuru Mungu')]; const share = ['share', '💌', t('Share with someone', 'Mshirikishe mtu')]; const q1 = ['ask', '💬', seeks.value ? t('I have a question first', 'Nina swali kwanza') : t('Ask a question', 'Uliza swali')]; const later = ['later', '🔖', t('Not now', 'Si sasa')]; const already = ['already', '🙌', t('I am saved already', 'Tayari nimeokoka')];
    return way.value === 'saved' ? [thank, share, q1] : way.value === 'unknown' ? [yes, q1, later, already] : [yes, q1, later];
});
const choose = async (k) => { if (k === 'already') { state.value.way = 'saved'; k = 'thank'; } count(way.value === 'saved'); reply.value = null; asking.value = k === 'ask'; closing.value = k === 'ask' ? null : k; state.value.done = k !== 'later'; keep(); if (k === 'pray' && !prayer.value) { try { prayer.value = await api('GET', 'public/legal/prayer'); } catch (e) { say(e.message); } } await nextTick(); back.value?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); };
const prayed = async () => { busy.value = true; try { if (me.value && me.value.about?.saved !== 'yes') await api('PUT', 'about/salvation', { saved: 'yes', saved_when: today().slice(0, 7), saved_ready: null, prayed: true }); closing.value = 'home'; } catch (e) { say(e.message); } finally { busy.value = false; } };
const link = `${location.origin}/safari`; const words = computed(() => t(`I took this short journey about salvation and thought of you. It takes five minutes: ${link}`, `Nimepitia safari hii fupi kuhusu wokovu, nikakukumbuka. Inachukua dakika tano: ${link}`));
const copy = () => navigator.clipboard.writeText(words.value).then(() => say(t('Copied', 'Imenakiliwa')), () => say(link));
onMounted(() => { if (state.value.at > STOPS.length) state.value.at = 0; });
</script>

<template>
    <article v-if="shown" ref="top" class="safari">
        <template v-if="!state.at">
            <div class="first"><div class="big" aria-hidden="true">🧭</div><h1 tabindex="-1">{{ t('A short journey of salvation', 'Safari Fupi ya Wokovu') }}</h1><p class="lead mb-0">{{ me ? t(`Welcome, ${me.name}.`, `Karibu, ${me.name}.`) : t('Welcome.', 'Karibu.') }} {{ x(c.open[way]) }}</p></div>
            <div class="mean"><p class="mb-0"><template v-for="(b, i) in bits(raw(c.meaning))" :key="i"><b v-if="b.b">{{ b.s }}</b><template v-else>{{ b.s }}</template></template></p></div>
            <fieldset v-if="!known"><legend class="h5">{{ t('Where are you today? You do not have to answer.', 'Uko wapi leo? Si lazima ujibu.') }}</legend><div class="chips"><button v-for="[k, l] in [['not_saved', t('I am starting fresh', 'Naanza upya')], ['unsure', t('I have questions', 'Nina maswali')], ['saved', t('I am saved already', 'Tayari nimeokoka')]]" :key="k" type="button" :aria-pressed="state.way === k" @click="state.way = state.way === k ? null : k; keep()">{{ l }}</button></div></fieldset>
            <ol class="map"><li v-for="(s, i) in c.stops" :key="i"><span aria-hidden="true">{{ s.icon }}</span>{{ x(s.title) }}</li></ol>
            <button type="button" class="btn btn-primary btn-lg" @click="go(1)">{{ t('Begin', 'Anza safari') }}</button>
            <RouterLink v-if="me && can.admin" class="btn btn-outline-primary" :to="{ name: 'journey-words' }">{{ t('Change the words', 'Badili maneno') }}</RouterLink>
        </template>

        <template v-else>
            <div class="way" role="img" :aria-label="t(`Stop ${state.at} of 4`, `Kituo cha ${state.at} kati ya 4`)"><i v-for="n in 4" :key="n" :class="{ on: n <= state.at }"></i></div>
            <header><span class="big" aria-hidden="true">{{ stop.icon }}</span><div><small>{{ t(`Stop ${state.at} of 4`, `Kituo cha ${state.at} kati ya 4`) }}</small><h2 tabindex="-1" class="mb-0">{{ x(stop.title) }}</h2></div></header>
            <p class="hook"><b>{{ x(stop.hook) }}</b></p>
            <p v-for="(p, i) in stop.text" :key="i" class="mb-0"><template v-for="(b, j) in bits(raw(p))" :key="j"><b v-if="b.b">{{ b.s }}</b><template v-else>{{ b.s }}</template></template></p>
            <blockquote class="mb-0"><p class="mb-1">“{{ x(stop.verse[0]) }}”</p><footer>{{ x(stop.verse[1]) }}</footer></blockquote>

            <div v-if="stop.kind === 'choice'" class="ask"><h3 class="h5">{{ x(stop.ask) }}</h3><div class="d-grid gap-2"><button v-for="(o, i) in stop.options" :key="i" type="button" class="opt" :aria-pressed="picked === i" @click="pick(i)">{{ x(o[0]) }}</button></div></div>
            <form v-else-if="stop.kind === 'line'" class="ask" @submit.prevent="pick(!!line.trim())"><label class="h5" for="safari-line">{{ x(stop.ask) }}</label><input id="safari-line" v-model="line" class="form-control" maxlength="140" autocomplete="off" :placeholder="t('One line is enough', 'Mstari mmoja unatosha')"><p class="small text-secondary my-2">{{ t('This stays on your phone. Nobody else sees it.', 'Hii inabaki kwenye simu yako. Hakuna mwingine anayeiona.') }}</p><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="!line.trim()">{{ t('Keep it', 'Weka') }}</button><button type="button" class="btn btn-outline-primary" @click="pick(false)">{{ t('I will think about it quietly', 'Nitatafakari kimya kimya') }}</button></div></form>
            <div v-else class="ask"><h3 class="h5">{{ way === 'saved' ? t('How would you like to finish?', 'Ungependa kumalizaje?') : t('Would you like to be saved?', 'Je, ungependa kuokoka?') }}</h3><p v-if="seeks" class="text-secondary">{{ t('Any answer is welcome. Nobody will push you.', 'Jibu lolote linakaribishwa. Hakuna atakayekulazimisha.') }}</p><div class="d-grid gap-2"><button v-for="[k, sign, l] in ends" :key="k" type="button" class="opt" :aria-pressed="closing === k || (k === 'yes' && ['pray', 'home'].includes(closing)) || (k === 'ask' && asking)" @click="choose(k)"><span aria-hidden="true">{{ sign }}</span> {{ l }}</button></div></div>

            <div ref="back" aria-live="polite" class="d-grid gap-3">
                <p v-if="stop.kind === 'choice' && picked !== undefined" class="said mb-0">{{ x(stop.options[picked][1]) }}</p><p v-if="stop.kind === 'line' && picked !== undefined" class="said mb-0">{{ x(picked ? stop.after : stop.skipped) }}</p>
                <div v-if="closing === 'yes'" class="said"><template v-if="given"><h3 class="h5">{{ t('KDTC has received your information.', 'KDTC imepokea taarifa zako.') }}</h3><p>{{ t('Someone will contact you and pray with you. You do not have to wait for them: God hears you now.', 'Mtu atawasiliana nawe na kuomba pamoja nawe. Si lazima umsubiri: Mungu anakusikia sasa.') }}</p><button type="button" class="btn btn-primary" @click="choose('pray')">{{ t('Pray now', 'Omba sasa') }}</button></template>
                    <form v-else class="d-grid gap-3" @submit.prevent="give"><div><h3 class="h5">{{ t('That is wonderful.', 'Hilo ni jambo jema sana.') }}</h3><p class="mb-0">{{ t('Send your information to KDTC. Someone will contact you for a word of prayer.', 'Tuma taarifa zako KDTC. Mtu atawasiliana nawe kwa ajili ya neno la maombi.') }}</p></div>
                        <p v-if="me" class="mb-0"><b>{{ me.name }}</b><br>{{ me.phone }}</p><template v-else><FormField name="name" :form="info" :label="t('Your name', 'Jina lako')" autocomplete="name" maxlength="120" required /><FormField name="phone" type="tel" :form="info" :label="t('Phone number', 'Namba ya simu')" autocomplete="tel" required /><FormField name="region" :form="info" :label="t('Region (if you like)', 'Mkoa (ukipenda)')" :empty="t('Choose', 'Chagua')" :options="REGIONS.map((r) => ({ value: r, label: r }))" /></template>
                        <FormField name="call_time" :form="info" :label="t('When may we call you?', 'Tukupigie muda gani?')" :options="options(TIMES)" /><FormField name="note" type="textarea" rows="2" maxlength="500" :form="info" :label="t('Anything you want us to pray about? (if you like)', 'Kuna jambo ungependa tuliombee? (ukipenda)')" />
                        <FormField v-if="!me" name="agree" type="checkbox" :form="info" :label="t('I agree that KDTC keeps this and contacts me about salvation. If I am under 18, my parent or guardian knows.', 'Nakubali KDTC ihifadhi taarifa hizi na iwasiliane nami kuhusu wokovu. Kama nina umri chini ya miaka 18, mzazi au mlezi wangu anajua.')" /><p class="small mb-0">{{ t('Only those who care for people at KDTC see this.', 'Wanaoona taarifa hizi ni wanaofuatilia watu KDTC tu.') }}</p>
                        <p v-if="info.problem" class="text-danger mb-0">{{ info.problem }}</p><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" :disabled="info.sending">{{ t('Send to KDTC', 'Tuma KDTC') }}</button><button type="button" class="btn btn-outline-primary" @click="choose('pray')">{{ t('I want to pray now', 'Nataka kuomba sasa') }}</button></div></form></div>
                <div v-if="closing === 'pray'" class="said"><b>{{ t('Say this slowly, from your heart. Your own words are good too.', 'Sema hivi polepole, kutoka moyoni. Maneno yako mwenyewe pia ni mazuri.') }}</b><p class="pray">{{ prayer?.[locale.lang] ?? '…' }}</p><div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-primary" :disabled="busy || !prayer" @click="prayed">{{ t('I have prayed this', 'Nimeomba hivi') }}</button><button type="button" class="btn btn-outline-primary" @click="closing = null">{{ t('Not yet', 'Bado') }}</button></div><p v-if="me && me.about?.saved !== 'yes'" class="small mb-0 mt-2">{{ t('When you press “I have prayed this”, those who care for members are told, so that someone can welcome you.', 'Ukibonyeza “Nimeomba hivi”, wanaofuatilia wanachama wataarifiwa ili mtu akukaribishe.') }}</p></div>
                <div v-if="closing === 'home'" class="said"><h3 class="h4">{{ t('Welcome home. 🏠', 'Karibu nyumbani. 🏠') }}</h3><p>{{ t('We rejoice with you. Like a new plant, grow a little each day: talk to God, read the Bible, and walk with others.', 'Tunafurahi pamoja nawe. Kama mche mpya, kua kidogo kila siku: zungumza na Mungu, soma Biblia, na tembea na wengine.') }}</p><div class="d-flex flex-wrap gap-2 mb-3"><template v-if="me?.status === 'active'"><RouterLink class="btn btn-primary" :to="{ name: 'bible' }">{{ t('Read the Bible', 'Soma Biblia') }}</RouterLink><RouterLink class="btn btn-outline-primary" :to="{ name: 'classes' }">{{ t('Join a class', 'Jiunge na darasa') }}</RouterLink></template><RouterLink v-else-if="!me" class="btn btn-primary" :to="{ name: 'register' }">{{ t('Join KDTC', 'Jiunge na KDTC') }}</RouterLink></div><HelpLine topic="prayer" :label="t('Talk to someone', 'Zungumza na mtu')" :words="t('Shalom KDTC, I have just prayed to receive Jesus.', 'Shalom KDTC, nimeomba sasa hivi kumpokea Yesu.')" /></div>
                <div v-if="closing === 'thank'" class="said"><b>{{ t('Stand on the same foundation again, and give thanks:', 'Simama tena kwenye msingi uleule, na umshukuru:') }}</b><p class="pray mb-0">{{ x(c.thanks) }}</p></div>
                <div v-if="closing === 'share'" class="said"><p>{{ words }}</p><div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" :href="`https://wa.me/?text=${encodeURIComponent(words)}`" target="_blank" rel="noopener"><Icon name="whatsapp" /> WhatsApp</a><button type="button" class="btn btn-outline-primary" @click="copy">{{ t('Copy the message', 'Nakili ujumbe') }}</button></div></div>
                <div v-if="closing === 'later'" class="said"><p class="mb-0">{{ t('Kept. 🔖 This phone remembers where you are. Come back whenever you like; the door stays open.', 'Imehifadhiwa. 🔖 Simu hii itakumbuka ulipofika. Rudi wakati wowote; mlango unabaki wazi.') }}</p></div>
            </div>

            <div v-if="asking" class="ask qs"><h3 class="h5">{{ t('What would you like to ask?', 'Ungependa kuuliza nini?') }}</h3><form class="d-flex gap-2" @submit.prevent="ask"><input v-model="q" class="form-control" maxlength="500" :aria-label="t('Your question', 'Swali lako')" :placeholder="t('Write your question', 'Andika swali lako')"><button class="btn btn-primary" :disabled="!q.trim()">{{ t('Ask', 'Uliza') }}</button></form>
                <div v-if="reply" class="said mt-3" aria-live="polite"><b>{{ reply.q }}</b>
                    <template v-if="reply.hard"><p class="mt-2">{{ t('I am really glad you said this. You matter, and you should not carry it alone. Please talk to someone now: a person near you whom you trust, or KDTC below. If you are in danger, call 112.', 'Nashukuru sana umesema hili. Wewe ni wa thamani, na hupaswi kulibeba peke yako. Tafadhali zungumza na mtu sasa: mtu wa karibu unayemwamini, au KDTC hapa chini. Kama uko hatarini, piga 112.') }}</p><HelpLine topic="prayer" :label="t('Talk to someone now', 'Zungumza na mtu sasa')" /></template>
                    <template v-else><p class="mt-2 mb-2">{{ reply.pair ? x(reply.pair.a) : t('That is a good question, and it deserves a real person. Someone from KDTC can answer you.', 'Hilo ni swali zuri, na linastahili mtu halisi. Mtu wa KDTC anaweza kukujibu.') }}</p></template>
                    <p v-if="sent" class="mb-0"><b>{{ t('Sent. Someone from KDTC will contact you.', 'Limetumwa. Mtu kutoka KDTC atawasiliana nawe.') }}</b></p><template v-else-if="me"><p v-if="form.problem" class="text-danger mb-2">{{ form.problem }}</p><button type="button" class="btn btn-sm" :class="reply.pair ? 'btn-outline-primary' : 'btn-primary'" :disabled="form.sending" @click="send">{{ t('Send it to KDTC, to talk with someone', 'Itume KDTC, nizungumze na mtu') }}</button></template><HelpLine v-else-if="!reply.hard" topic="prayer" :label="t('Ask a person', 'Muulize mtu')" :words="reply.q" />
                    <p v-if="state.at < 4 && !reply.hard" class="mt-3 mb-0">{{ t('Are you ready for the next stop?', 'Uko tayari kwa kituo kinachofuata?') }}</p></div>
                <p class="mt-3 mb-2"><b>{{ t('Others have asked', 'Wengine wameuliza') }}</b></p><div class="chips"><button v-for="(a, i) in c.answers" :key="i" type="button" @click="answer(a)">{{ x(a.q) }}</button></div></div>

            <div class="move"><button type="button" class="btn btn-outline-primary" @click="go(state.at - 1)">{{ t('Back', 'Rudi') }}</button><button v-if="stop.kind !== 'end' && !asking" type="button" class="btn btn-link" @click="asking = true">{{ t('I have a question', 'Nina swali') }}</button><button v-if="stop.kind !== 'end'" type="button" class="btn btn-primary" :disabled="!ready" @click="go(state.at + 1)">{{ t('Next stop', 'Kituo kinachofuata') }}</button><button v-else type="button" class="btn btn-link" @click="again">{{ t('Start again', 'Anza tena') }}</button></div>
        </template>
        <p class="small text-secondary mb-0">{{ t('From the teaching of', 'Kutoka kwenye mafundisho ya') }} <i>Safari ya Kugundua Kusudi</i>, Eng. Kabenda Balete</p>
    </article>
</template>

<style scoped>
.safari { display: grid; gap: 1.1rem; max-width: 660px; margin: 0 auto; scroll-margin-top: 76px; font-size: 1.08rem; line-height: 1.6; } h1:focus, h2:focus { outline: none; } .big { font-size: 2.6rem; line-height: 1; } .first { display: grid; gap: .7rem; } header { display: flex; align-items: center; gap: .9rem; } header small { color: var(--t-dim); font-weight: 700; }
.mean { padding: 1rem 1.1rem; border-radius: .8rem; background: var(--k-deep); color: #f4f1e6; } .mean b { color: var(--k-gold); } .map { list-style: none; margin: 0; padding: 0; } .map li { display: flex; gap: .8rem; padding: .55rem 0; border-top: 1px solid var(--c-line); font-weight: 700; }
.way { display: grid; grid-template-columns: repeat(4, 1fr); gap: .35rem; } .way i { height: 7px; border-radius: 9px; background: var(--c-track); } .way .on { background: var(--k-gold); } .hook { margin: 0; font-size: 1.25rem; line-height: 1.35; } blockquote { padding: .7rem 1rem; border-left: 4px solid var(--k-gold); background: var(--c-soft); border-radius: .4rem; } blockquote footer { color: var(--t-dim); font-weight: 700; }
.ask { padding: 1.1rem; border-radius: .9rem; background: var(--c-card); border: 1px solid var(--c-line); } .opt { min-height: 50px; padding: .6rem .9rem; border: 1px solid var(--c-field); border-radius: .6rem; background: var(--c-raise); color: inherit; font-weight: 700; text-align: left; } .opt:hover { background: var(--c-soft); } .opt[aria-pressed='true'] { border: 2px solid var(--t-act); background: var(--c-ok); }
.said { padding: .9rem 1.1rem; border-radius: .2rem .9rem .9rem .9rem; background: var(--c-note); animation: come .25s ease-out; } @keyframes come { from { opacity: 0; transform: translateY(8px); } } .pray { margin: .7rem 0 1rem; font-size: 1.15rem; line-height: 1.7; }
.chips { display: flex; flex-wrap: wrap; gap: .5rem; } .chips button { min-height: 44px; padding: .45rem 1rem; border: 1px solid var(--c-field); border-radius: 22px; background: var(--c-raise); color: inherit; font-weight: 600; text-align: left; } .chips [aria-pressed='true'] { background: var(--k-act); border-color: transparent; color: #fff; } .move { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .5rem; } @media (prefers-reduced-motion: reduce) { .said { animation: none; } }
</style>

<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import Icon from '../Icon.vue';
import { change, chat, line, send, writing } from '../../chat';
import { can, say } from '../../store';
import { t } from '../../i18n';
/** Where a message is written: words, pictures, documents, a voice note, an answer to another message, and @names in a group. */
const props = defineProps({ info: Object, reply: Object, edit: Object }); const emit = defineEmits(['done', 'sent']);
const text = ref(''); const box = ref(null); const loud = ref(false); const busy = ref(false); const picked = ref([]); const drafts = {};
const tall = () => nextTick(() => { const b = box.value; if (b) { b.style.height = 'auto'; b.style.height = `${Math.min(b.scrollHeight + 2, 140)}px`; } });
watch(() => props.info.id, (id, old) => { adding.value = smiles.value = false; if (old) drafts[old] = text.value; text.value = drafts[id] ?? ''; picked.value = []; loud.value = false; drop(); tall(); });
watch(() => props.edit, (m) => { text.value = m?.text ?? ''; tall(); if (m) box.value?.focus(); }); watch(() => props.reply, (m) => { if (m) box.value?.focus(); });

// @names
const word = ref(null);
const look = () => { tall(); if (text.value.trim() && !props.edit) writing(props.info.id); const m = props.info.type === 'group' && text.value.slice(0, box.value.selectionStart).match(/(?:^|\s)@([^\s@]{0,20})$/); word.value = m ? m[1].toLowerCase() : null; };
const people = computed(() => (word.value === null ? [] : (props.info.members ?? []).filter((p) => p.name.toLowerCase().split(' ').some((n) => n.startsWith(word.value))).slice(0, 5)));
const take = (p) => { const at = box.value.selectionStart; const from = text.value.slice(0, at).lastIndexOf('@'); text.value = `${text.value.slice(0, from)}@${p.name} ${text.value.slice(at)}`; picked.value.push(p); word.value = null; nextTick(() => box.value.focus()); };

async function go() {
    const words = text.value.trim(); if (!words || busy.value) return;
    if (props.edit) { busy.value = true; try { await change('PUT', `messages/${props.edit.id}`, { text: words }); text.value = ''; emit('done'); } catch (e) { say(e.message); } finally { busy.value = false; tall(); } return; }
    const extra = { reply: props.reply, announcement: loud.value, mentions: [...new Set(picked.value.filter((p) => words.includes(`@${p.name}`)).map((p) => p.id))] };
    text.value = ''; picked.value = []; loud.value = false; word.value = null; smiles.value = false; tall(); send(props.info.id, { text: words, ...extra }); emit('done'); emit('sent'); box.value.focus();
}
const phone = matchMedia('(pointer: coarse)').matches;
const key = (e) => { if (e.key === 'Escape') { adding.value = smiles.value = false; word.value = null; emit('done'); } if (e.key !== 'Enter' || e.shiftKey || e.isComposing) return; if (people.value.length) { e.preventDefault(); take(people.value[0]); } else if (!phone) { e.preventDefault(); go(); } };

// files
const accept = computed(() => ['image/*', ...(chat.files?.types ?? []).map((x) => `.${x}`)].join(','));
const early = (kind, blob) => { const max = chat.files[kind]; if (blob.size <= max * 1048576) return true; say(t(`This file is too big. The limit is ${max} MB.`, `Faili hili ni kubwa mno. Kikomo ni MB ${max}.`)); return false; };
/** Smaller for a phone's internet, and without the place where the picture was taken. */
async function smaller(f) {
    const i = await createImageBitmap(f, { imageOrientation: 'from-image' }); const k = Math.min(1, 1600 / Math.max(i.width, i.height));
    const c = Object.assign(document.createElement('canvas'), { width: Math.round(i.width * k), height: Math.round(i.height * k) }); const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(i, 0, 0, c.width, c.height);
    return { blob: await new Promise((r) => { c.toBlob(r, 'image/jpeg', 0.8); }), width: c.width, height: c.height };
}
async function files(list) {
    for (const f of [...list].slice(0, 10)) {
        const picture = f.type.startsWith('image/');
        try {
            if (picture) { const s = await smaller(f); if (early('image', s.blob)) send(props.info.id, { reply: props.reply, announcement: loud.value, file: { ...s, kind: 'image', name: f.name.replace(/\.[^.]*$/, '') + '.jpg' } }); } else if (!chat.files.types.includes(f.name.split('.').pop().toLowerCase())) say(t('This kind of file cannot be sent. Send a picture, PDF, Word, Excel or PowerPoint.', 'Aina hii ya faili haitumiki. Tuma picha, PDF, Word, Excel au PowerPoint.'));
            else if (early('file', f)) send(props.info.id, { reply: props.reply, announcement: loud.value, file: { blob: f, kind: 'file', name: f.name } });
        } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); }
    }
    loud.value = false; emit('done'); emit('sent');
}
const adding = ref(false); const smiles = ref(false); const EMOJI = '🙏 ❤️ 😊 😀 😂 🤣 😍 🥰 😇 🤗 😉 🙂 😅 😢 😭 😔 😮 🤔 😴 🤒 👍 👏 🙌 💪 🤝 👋 ✋ 👌 ✌️ ☝️ 🔥 ✨ 🌟 ⭐ 🎉 🎊 🎂 🎁 🕊️ ✝️ ⛪ 📖 🎵 🎤 🌿 🌸 🌻 ☀️ 🌧️ 🌍 💯 ✅ ❌ ❗ ❓ ⏰ 📅 📍 📞 🏠'.split(' ');
const put = (x) => { const b = box.value; const at = b.selectionStart ?? text.value.length; text.value = text.value.slice(0, at) + x + text.value.slice(b.selectionEnd ?? at); nextTick(() => { b.setSelectionRange(at + x.length, at + x.length); tall(); }); };
const choose = (e) => { const list = [...e.target.files]; e.target.value = ''; adding.value = false; if (list.length) files(list); };
const paste = (e) => { if (chat.files && e.clipboardData.files.length) { e.preventDefault(); files(e.clipboardData.files); } };

// voice
const rec = ref(null); const secs = ref(0); let clockId; const LONG = 300;
const canRecord = !!(navigator.mediaDevices?.getUserMedia && window.MediaRecorder);
async function record() {
    let stream; try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { say(t('KDTC may not use the microphone. Allow it in the settings of the browser.', 'KDTC hairuhusiwi kutumia maikrofoni. Iruhusu kwenye mipangilio ya kivinjari.')); return; }
    const type = ['audio/mp4;codecs=mp4a.40.2', 'audio/webm;codecs=opus', 'audio/mp4', 'audio/webm', 'audio/ogg'].find((x) => MediaRecorder.isTypeSupported(x));
    const r = new MediaRecorder(stream, { mimeType: type, audioBitsPerSecond: 32000 }); const bits = []; const id = props.info.id; const reply = props.reply; let keep = false;
    r.ondataavailable = (e) => bits.push(e.data);
    r.onstop = () => { stream.getTracks().forEach((x) => x.stop()); clearInterval(clockId); const seconds = Math.max(1, Math.round(secs.value)); rec.value = null; if (!keep) return; const ext = /mp4/.test(r.mimeType) ? 'm4a' : /ogg/.test(r.mimeType) ? 'ogg' : 'webm'; const blob = new Blob(bits, { type: r.mimeType.split(';')[0] }); if (early('voice', blob)) send(id, { reply, file: { blob, kind: 'voice', name: `sauti.${ext}`, seconds } }); emit('done'); emit('sent'); };
    secs.value = 0; const from = Date.now(); clockId = setInterval(() => { secs.value = (Date.now() - from) / 1000; if (secs.value >= LONG) finish(); }, 250);
    rec.value = { stop: (yes) => { keep = yes; if (r.state !== 'inactive') r.stop(); } }; r.start(1000);
}
const finish = () => rec.value?.stop(true); const drop = () => rec.value?.stop(false);
onBeforeUnmount(drop); defineExpose({ files });
</script>

<template>
    <form class="compose" @submit.prevent="go">
        <div v-if="reply || edit" class="about"><div><b>{{ edit ? t('Changing your message', 'Unabadili ujumbe wako') : reply.name }}</b><span>{{ line(edit ?? reply) }}</span></div><button type="button" class="round" :aria-label="t('Cancel', 'Ghairi')" @click="$emit('done')"><Icon name="close" /></button></div>
        <ul v-if="people.length" class="names"><li v-for="p in people" :key="p.id"><button type="button" @click="take(p)"><Avatar :name="p.name" :src="p.photo" :size="30" /> {{ p.name }}</button></li></ul>
        <div v-if="adding" class="add"><label><span class="n3"><Icon name="image" :size="24" /></span>{{ t('Picture', 'Picha') }}<input type="file" class="visually-hidden" multiple accept="image/*" @change="choose"></label><label><span class="n2"><Icon name="file" :size="24" /></span>{{ t('Document', 'Hati') }}<input type="file" class="visually-hidden" multiple :accept="accept.replace('image/*,', '')" @change="choose"></label></div>
        <div v-if="smiles && !rec" class="smiles"><button v-for="x in EMOJI" :key="x" type="button" @click="put(x)">{{ x }}</button></div>
        <label v-if="!edit && ((info.leads && info.type === 'group') || (can.announce && info.type === 'announcement'))" class="loud"><input v-model="loud" type="checkbox" class="form-check-input"> {{ t('Send as an announcement: everyone gets a notice', 'Tuma kama tangazo: kila mtu atapata taarifa') }}</label>
        <div v-if="rec" class="row-in"><button type="button" class="round bad" :aria-label="t('Throw it away', 'Futa')" @click="drop"><Icon name="bin" :size="20" /></button><div class="rec" role="status"><i></i> {{ t('Recording', 'Inarekodi') }} <b class="num">{{ Math.floor(secs / 60) }}:{{ String(Math.floor(secs % 60)).padStart(2, '0') }}</b></div><button type="button" class="round go" :aria-label="t('Send the voice note', 'Tuma sauti')" @click="finish"><Icon name="send" :size="20" /></button></div>
        <div v-else class="row-in"><div class="field"><button type="button" class="round" :aria-label="t('Emoji', 'Emoji')" :aria-expanded="smiles" @click="smiles = !smiles; adding = false"><Icon name="smile" :size="22" /></button>
            <textarea ref="box" v-model="text" rows="1" maxlength="4000" dir="auto" :placeholder="t('Write a message', 'Andika ujumbe')" :aria-label="t('Write a message', 'Andika ujumbe')" @input="look" @keydown="key" @paste="paste"></textarea>
            <template v-if="chat.files && !edit"><button type="button" class="round" :aria-label="t('Picture or document', 'Picha au hati')" :aria-expanded="adding" @click="adding = !adding; smiles = false"><Icon name="clip" :size="22" /></button><label v-if="phone && !text" class="round"><Icon name="camera" :size="22" /><span class="visually-hidden">{{ t('Take a picture', 'Piga picha') }}</span><input type="file" class="visually-hidden" accept="image/*" capture="environment" @change="choose"></label></template></div>
            <button v-if="!text.trim() && chat.files && canRecord && !edit" type="button" class="round go" :aria-label="t('Record a voice note', 'Rekodi sauti')" @click="record"><Icon name="mic" :size="21" /></button><button v-else class="round go" :disabled="!text.trim() || busy" :aria-label="t('Send', 'Tuma')"><Icon name="send" :size="20" /></button></div>
    </form>
</template>

<style scoped>
.compose { position: relative; padding: .35rem .5rem .5rem; background: var(--c-chat); } .row-in { display: flex; align-items: flex-end; gap: .45rem; } .field { flex: 1; min-width: 0; display: flex; align-items: flex-end; border-radius: 1.5rem; background: var(--c-raise); box-shadow: 0 1px 2px #0b1c2230; }   .field .round { width: 42px; } .field:focus-within { box-shadow: 0 0 0 2px var(--t-act); }
.add { display: flex; gap: 1.6rem; padding: .9rem 1.2rem; margin-bottom: .4rem; border-radius: 1rem; background: var(--c-card); box-shadow: 0 1px 3px #0b1c2240; } .add label { display: grid; justify-items: center; gap: .3rem; font-weight: 700; font-size: .95rem; cursor: pointer; } .add span { width: 56px; height: 56px; display: grid; place-items: center; border-radius: 50%; color: #fff; } .add .visually-hidden { width: 1px; height: 1px; } .n3 { background: #7b4a8e; } .n2 { background: #4d5fa8; } .add label:focus-within span { outline: 3px solid var(--k-gold); }
.smiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(44px, 1fr)); max-height: 200px; overflow-y: auto; margin-bottom: .4rem; padding: .4rem; border-radius: 1rem; background: var(--c-card); box-shadow: 0 1px 3px #0b1c2240; } .smiles button { height: 44px; border: 0; border-radius: .5rem; background: none; font-size: 1.5rem; line-height: 1; } .smiles button:hover { background: var(--c-soft); }
textarea { flex: 1; min-width: 0; resize: none; min-height: 48px; padding: .7rem .1rem; border: 0; outline: none; background: none; color: inherit; line-height: 1.35; }
.round { flex: none; width: 48px; height: 48px; display: grid; place-items: center; border: 0; border-radius: 50%; background: none; color: var(--t-dim); cursor: pointer; } .round:hover, .round:focus-within { background: var(--c-soft); } .go { background: var(--k-act); color: #fff; } .go:hover { background: #17534b; } .go:disabled { opacity: .45; } .bad { color: var(--t-bad); }
.about { display: flex; align-items: center; margin-bottom: .4rem; padding-left: .7rem; border-left: 4px solid var(--k-gold); background: var(--c-card); border-radius: .4rem; } .about div { flex: 1; min-width: 0; display: grid; } .about span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.names { position: absolute; bottom: 100%; left: .6rem; right: .6rem; max-width: 420px; margin: 0 0 .3rem; padding: .3rem; list-style: none; border-radius: .6rem; background: var(--c-card); border: 1px solid var(--c-line); box-shadow: 0 -8px 30px #0003; } .names button { display: flex; align-items: center; gap: .6rem; width: 100%; min-height: 44px; border: 0; border-radius: .4rem; background: none; color: inherit; text-align: left; } .names button:hover { background: var(--c-soft); }
.loud { display: flex; gap: .5rem; width: fit-content; margin-bottom: .4rem; border-radius: .6rem; background: var(--c-card); align-items: center; padding: .4rem .8rem; font-size: .95rem; } .loud input { margin-top: 0; } .rec { flex: 1; padding: 0 1rem; border-radius: 1.5rem; background: var(--c-raise); display: flex; align-items: center; gap: .6rem; min-height: 46px; } .rec i { width: 12px; height: 12px; border-radius: 50%; background: var(--t-star); animation: beat 1.2s infinite; } @keyframes beat { 50% { opacity: .25; } }
</style>

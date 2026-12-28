<script setup>
import { computed, ref } from 'vue';
import Icon from '../Icon.vue';
import VoiceNote from './VoiceNote.vue';
import { line, tone } from '../../chat';
import { me } from '../../store';
import { clock, t } from '../../i18n';
/** One message. 'mark' = sent, delivered or read, only for one's own. */
const props = defineProps({ m: Object, first: Boolean, group: Boolean, mark: String, readBy: Number, names: Object, on: Boolean });
const emit = defineEmits(['menu', 'react', 'jump', 'picture', 'again', 'forget', 'reply', 'write']);
const mine = computed(() => props.m.user_id === me.value.id);
const src = computed(() => props.m.local ?? `/api/chat/files/${props.m.id}`);
const time = computed(() => { const d = new Date(props.m.at * 1000); return clock(`${d.getHours()}:${d.getMinutes()}`); });
const size = computed(() => { const n = props.m.file?.size ?? 0; return n > 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`; });
/** Addresses and the names of people mentioned stand out. Everything is plain text; nothing of it becomes HTML. */
const parts = computed(() => {
    const names = props.m.mentions.map((id) => props.names?.[id]).filter(Boolean).map((n) => '@' + n.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    const find = new RegExp(`(https?://[^\\s<>"]+${names.length ? '|' + names.join('|') : ''})`, 'gi');
    // The pieces between the matches are at the even places.
    return (props.m.text ?? '').split(find).flatMap((x, i) => {
        if (!x) return []; if (i % 2 === 0) return [{ text: x }]; if (x[0] === '@') return [{ text: x, at: true }];
        const end = x.match(/[.,;:!?)']+$/)?.[0] ?? ''; const url = end ? x.slice(0, -end.length) : x; return [{ text: url, url }, ...(end ? [{ text: end }] : [])];
    });
});
const video = computed(() => props.m.link?.url.match(/(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|live\/|shorts\/))([\w-]{11})/)?.[1]);
const SIGNS = { pray: '🙏', heart: '❤️', like: '👍', amen: 'AMEN' };
// On a phone: hold a message for what can be done with it, or pull it to the right to answer.
const pull = ref(0); let from = null; let hold; let held = false; const able = () => props.m.id && !props.m.deleted;
const end = () => { clearTimeout(hold); from = null; };
const press = (e) => { held = false; if (e.pointerType === 'mouse' || !able() || e.target.closest('input[type=range]')) return; from = [e.clientX, e.clientY]; clearTimeout(hold); hold = setTimeout(() => { held = true; from = null; pull.value = 0; navigator.vibrate?.(12); emit('menu', props.m); }, 480); };
const slide = (e) => { if (!from) return; const [x, y] = [e.clientX - from[0], e.clientY - from[1]]; if (Math.hypot(x, y) > 9) clearTimeout(hold); pull.value = x > 12 && x > Math.abs(y) * 1.5 ? Math.min(72, x - 12) : 0; };
const lift = () => { if (from && pull.value > 48) emit('reply', props.m); pull.value = 0; end(); }; const lost = () => { pull.value = 0; end(); };
const calm = (e) => { if (held) { e.preventDefault(); e.stopPropagation(); held = false; } };
const touch = matchMedia('(pointer: coarse)').matches; const quiet = (e) => { if (touch && able()) e.preventDefault(); };
// The time stands at the end of the last line when there is room for it.
const inline = computed(() => props.m.text && !props.m.link && !props.m.deleted && props.m.state !== 'failed');
const room = computed(() => { const own = props.m.user_id === me.value.id; return `${(time.value.length * 0.44 + (own ? 1.45 : 0) + (props.m.edited ? 4.6 : 0) + (props.m.pinned ? 1.2 : 0) + (own && props.group && props.readBy ? 1.1 : 0) + 0.5).toFixed(2)}rem`; });
const TICK = { sent: () => t('Sent', 'Umetumwa'), delivered: () => t('Delivered', 'Umefika'), read: () => t('Read', 'Umesomwa'), sending: () => t('Sending', 'Unatumwa') };
</script>

<template>
    <p v-if="m.type === 'system'" class="system">{{ line(m) }}</p>
    <div v-else class="line" :class="{ mine, first, on, pulled: pull }" :style="pull ? { transform: `translateX(${pull}px)` } : null" @pointerdown="press" @pointermove="slide" @pointerup="lift" @pointercancel="lost" @click.capture="calm" @contextmenu="quiet"><span v-if="pull" class="hint" :class="{ now: pull > 48 }"><Icon name="reply" :size="18" /></span><button v-if="group && !mine" type="button" class="face" :class="{ hidden: !first }" :disabled="!m.user_id" tabindex="-1" aria-hidden="true" @click="$emit('write', m.user_id)"><Avatar :name="m.name ?? '?'" :tone="tone(m.name)" :size="32" /></button>
        <div class="bubble" :class="{ note: m.announcement, gone: m.deleted }">
            <button v-if="group && !mine && first" type="button" class="who" :disabled="!m.user_id" :title="m.user_id ? t(`Write to ${m.name} alone`, `Mwandikie ${m.name} faraghani`) : null" :style="{ color: `var(--n-${tone(m.name)})` }" @click="$emit('write', m.user_id)">{{ m.name ?? t('Former member', 'Aliyekuwa mwanachama') }}</button>
            <div v-if="m.announcement && !m.deleted" class="kind"><Icon name="announce" /> {{ t('Announcement', 'Tangazo') }}</div>
            <button v-if="m.reply && !m.deleted" type="button" class="quote" @click="$emit('jump', m.reply.id)"><b>{{ m.reply.name ?? t('Former member', 'Aliyekuwa mwanachama') }}</b><span>{{ line(m.reply) }}</span></button>
            <template v-if="m.deleted"><i>{{ line(m) }}</i></template>
            <template v-else>
                <button v-if="m.type === 'image'" type="button" class="pic" :style="m.data?.width ? { aspectRatio: `${m.data.width} / ${m.data.height}`, width: `min(${Math.min(280, Math.round(320 * m.data.width / m.data.height))}px, 66vw)` } : null" :aria-label="t('Open the picture', 'Fungua picha')" @click="$emit('picture', { src, m })"><img :src="src" :alt="m.text ?? t('Picture', 'Picha')" loading="lazy"></button>
                <VoiceNote v-else-if="m.type === 'voice'" :src="src" :seconds="m.data?.seconds" />
                <a v-else-if="m.type === 'file'" class="doc" :href="m.id ? src : undefined" target="_blank" rel="noopener"><Icon name="file" :size="26" /><span><b>{{ m.file?.name }}</b><small>{{ size }}</small></span></a>
                <div v-if="m.text" class="text" dir="auto"><template v-for="(p, i) in parts" :key="i"><a v-if="p.url" :href="p.url" target="_blank" rel="noopener noreferrer nofollow">{{ p.text }}</a><b v-else-if="p.at" class="at">{{ p.text }}</b><template v-else>{{ p.text }}</template></template><i v-if="inline" class="gap" :style="{ width: room }"></i></div>
                <a v-if="m.link" class="link" :href="m.link.url" target="_blank" rel="noopener noreferrer nofollow"><img v-if="video" :src="`https://i.ytimg.com/vi/${video}/mqdefault.jpg`" alt="" loading="lazy"><small>{{ m.link.site }}</small><b>{{ m.link.title }}</b><span v-if="m.link.about">{{ m.link.about }}</span></a>
            </template>
            <div class="foot" :class="{ inline }"><Icon v-if="m.pinned" name="pin" /><span v-if="m.edited && !m.deleted">{{ t('edited', 'umehaririwa') }}</span><time>{{ time }}</time>
                <span v-if="mine && !m.deleted && m.state !== 'failed'" class="tick" :class="mark" role="img" :aria-label="TICK[mark]()" :title="TICK[mark]()"><Icon :name="mark === 'sending' ? 'clock' : mark === 'sent' ? 'tick' : 'ticks'" /></span><span v-if="mine && group && readBy" class="num">{{ readBy }}</span></div>
            <div v-if="m.state === 'sending' && m.job?.file" class="progress"><div class="progress-bar" :style="{ width: m.job.sent + '%' }"></div></div>
            <div v-if="m.state === 'failed'" class="failed" role="alert"><span>{{ t('Not sent.', 'Haujatumwa.') }} {{ m.problem }}</span><button type="button" @click="$emit('again', m)">{{ t('Try again', 'Jaribu tena') }}</button><button type="button" @click="$emit('forget', m)">{{ t('Remove', 'Ondoa') }}</button></div>
            <button v-if="m.id && !m.deleted" type="button" class="menu" :aria-label="t('Reply, react and more', 'Jibu, weka hisia na mengine')" @click="$emit('menu', m)"><Icon name="down" :size="16" /></button>
            <div v-if="Object.keys(m.reactions).length" class="signs"><button v-for="(who, k) in m.reactions" :key="k" type="button" :class="{ own: who.includes(me.id), amen: k === 'amen' }" :aria-pressed="who.includes(me.id)" :aria-label="`${SIGNS[k]} ${who.length}`" @click="$emit('react', m, k)">{{ SIGNS[k] }}<span v-if="who.length > 1" class="num">{{ who.length }}</span></button></div>
        </div>
    </div>
</template>

<style scoped>
.system { align-self: center; margin: .5rem auto; padding: .2rem .8rem; border-radius: 99px; background: var(--c-soft); color: var(--t-dim); font-size: .92rem; text-align: center; }
.line { display: flex; gap: .45rem; align-items: flex-end; margin-top: 3px; max-width: min(86%, 620px); position: relative; touch-action: pan-y; transition: transform .18s; } .pulled { transition: none; } .hint { position: absolute; left: -44px; top: 50%; width: 34px; height: 34px; margin-top: -17px; display: grid; place-items: center; border-radius: 50%; background: var(--c-card); color: var(--t-dim); } .hint.now { background: var(--k-act); color: #fff; } .line.first { margin-top: .7rem; } .mine { align-self: flex-end; } .face { align-self: flex-start; position: relative; display: flex; padding: 0; border: 0; border-radius: 50%; background: none; } .face::after { content: ''; position: absolute; inset: -6px; } .who { position: relative; display: block; border: 0; background: none; text-align: left; } .who::after { content: ''; position: absolute; inset: -8px -6px -3px; } .who:not(:disabled):hover { text-decoration: underline; } .hidden { visibility: hidden; }
.bubble { position: relative; min-width: 84px; padding: .38rem .6rem .3rem; border-radius: .8rem; background: var(--c-card); box-shadow: 0 1px 1.5px #0b1c2230; overflow-wrap: anywhere; } .mine .bubble { background: var(--c-ok); } .bubble.note { background: var(--c-note); }
.first .bubble::before { content: ''; position: absolute; top: 0; left: -8px; width: 14px; height: 14px; background: inherit; clip-path: polygon(0 0, 100% 0, 100% 100%); } .first.mine .bubble::before { left: auto; right: -8px; clip-path: polygon(0 0, 100% 0, 0 100%); } .first .bubble { border-top-left-radius: .15rem; } .first.mine .bubble { border-radius: .8rem .15rem .8rem .8rem; } .gone { color: var(--t-dim); }
.on .bubble { outline: 3px solid var(--k-gold); } .who { font-weight: 800; color: var(--t-act); padding: 0 1.4rem 0 0; } .kind { display: flex; align-items: center; gap: .4rem; font-weight: 800; font-size: .92rem; color: var(--t-warn); padding-right: 1.4rem; } .text { white-space: pre-line; } .gap { display: inline-block; height: 1px; } .at { color: var(--t-act); }
.quote { display: grid; width: 100%; margin: .1rem 0 .35rem; padding: .3rem .6rem; border: 0; border-left: 4px solid var(--k-gold); border-radius: .35rem; background: #8fb5af2e; color: inherit; text-align: left; font-size: .95rem; } .quote span { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.pic { display: block; max-width: 100%; padding: 0; margin: .1rem 0 .3rem; border: 0; border-radius: .6rem; overflow: hidden; background: var(--c-track); min-height: 60px; } .pic img { width: 100%; height: 100%; object-fit: cover; display: block; }
.doc { display: flex; align-items: center; gap: .6rem; padding: .3rem 1.2rem .3rem 0; color: inherit; text-decoration: none; min-height: 48px; } .doc span { display: grid; } .doc b { text-decoration: underline; } .doc small { color: var(--t-dim); }
.link { display: grid; margin: .4rem 0 .2rem; padding: .5rem .65rem; border-radius: .5rem; background: #8fb5af2e; color: inherit; text-decoration: none; max-width: 340px; } .link img { width: 100%; border-radius: .35rem; margin-bottom: .4rem; } .link small { color: var(--t-dim); } .link span { font-size: .95rem; color: var(--t-dim); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.foot { display: flex; justify-content: flex-end; align-items: center; gap: .35rem; font-size: .82rem; color: var(--t-dim); line-height: 1.3; } .foot.inline { margin-top: -1.15em; pointer-events: none; } .tick { font-size: 1.05rem; display: inline-flex; } .tick.read { color: var(--n-4); } .tick.sending { font-size: .8rem; }
.menu { position: absolute; top: 2px; right: 2px; width: 30px; height: 30px; display: grid; place-items: center; border: 0; border-radius: 50%; background: none; color: var(--t-dim); } .menu::after { content: ''; position: absolute; inset: -7px; } .menu:hover { background: #8fb5af40; } .menu { opacity: 0; } .line:hover .menu, .menu:focus-visible { opacity: 1; background: var(--c-raise); } @media (pointer: coarse) { .menu { opacity: 0 !important; pointer-events: none; } .bubble { user-select: none; -webkit-user-select: none; -webkit-touch-callout: none; } } .pic ~ .menu { top: 10px; right: 14px; background: #fffdf7d9; color: #142e36; }
.signs { display: flex; flex-wrap: wrap; gap: .25rem; margin: .25rem 0 -.75rem; } .signs button { display: inline-flex; gap: .3rem; align-items: center; min-height: 28px; padding: 0 .5rem; border-radius: 99px; border: 1px solid var(--c-line); background: var(--c-raise); color: var(--t-deep); font-size: .92rem; } .signs .own { border-color: var(--t-act); box-shadow: inset 0 0 0 1px var(--t-act); } .signs .amen { font-weight: 900; font-size: .8rem; } .line:has(.signs) { margin-bottom: .75rem; }
.failed { display: flex; flex-wrap: wrap; gap: .2rem .8rem; color: var(--t-bad); font-size: .92rem; } .failed button { border: 0; background: none; padding: .3rem 0; color: inherit; font-weight: 800; text-decoration: underline; } .progress { height: 6px; margin: .3rem 0; }
</style>

<script setup>
import { computed, reactive } from 'vue';
import Icon from './Icon.vue';
import { MENU_ICONS as M } from '../menuIcons';
import { clock, date, t, today } from '../i18n';
/** Actions by day. The same thing done several times in a row by one person is one line, opened with a tap. */
const props = defineProps({ rows: Array });
const ICON = { people: M.members, money: M.finance, teaching: M.classes, reports: M.reports, site: M.public, settings: M.setup };
const open = reactive(new Set());
const before = () => { const d = new Date(`${today()}T12:00:00`); d.setDate(d.getDate() - 1); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const heading = (day) => (day === today() ? t('Today', 'Leo') : day === before() ? t('Yesterday', 'Jana') : date(day));
const days = computed(() => { const out = [];
    for (const a of props.rows) {
        let d = out.at(-1); if (d?.day !== a.day) out.push(d = { day: a.day, groups: [] });
        const g = d.groups.at(-1); if (g && g.action === a.action && g.by === a.by) g.all.push(a); else d.groups.push({ ...a, all: [a] });
    }
    return out; });
const names = (g) => { const u = [...new Set(g.all.map((a) => a.subject).filter(Boolean))]; return u.length > 1 ? t(`${u[0]} and ${u.length - 1} more`, `${u[0]} na nyingine ${u.length - 1}`) : u[0]; };
const flip = (id) => (open.has(id) ? open.delete(id) : open.add(id));
</script>

<template>
    <div><section v-for="d in days" :key="d.day"><h3>{{ heading(d.day) }}</h3><ul>
        <li v-for="g in d.groups" :key="g.id"><component :is="g.all.length > 1 ? 'button' : 'div'" class="act" :type="g.all.length > 1 ? 'button' : null" :aria-expanded="g.all.length > 1 ? open.has(g.id) : null" @click="g.all.length > 1 && flip(g.id)">
            <span class="mark" :class="g.gone ? 'gone' : g.kind"><Icon :svg="ICON[g.kind]" :size="18" /></span>
            <span class="what"><b>{{ g.subject ? names(g) : g.action }}</b><span>{{ [g.subject ? g.action : null, g.by].filter(Boolean).join(' · ') }}</span></span>
            <span class="side"><time>{{ clock(g.time) }}</time><span v-if="g.all.length > 1" class="times">{{ t(`${g.all.length} times`, `mara ${g.all.length}`) }} <i :class="{ up: open.has(g.id) }" aria-hidden="true">⌄</i></span></span></component>
            <ol v-if="open.has(g.id)"><li v-for="a in g.all" :key="a.id"><span>{{ a.subject || a.action }}</span><time>{{ clock(a.time) }}</time></li></ol></li></ul></section></div>
</template>

<style scoped>
h3 { position: sticky; top: 0; z-index: 1; margin: 0; padding: .35rem 0; background: var(--c-card); color: var(--t-dim); font-size: .95rem; font-weight: 800; } ul, ol { list-style: none; margin: 0; padding: 0; } section + section { margin-top: .4rem; }
.act { display: flex; align-items: center; gap: .75rem; width: 100%; padding: .5rem 0; border: 0; background: none; color: inherit; text-align: left; line-height: 1.25; } ul > li + li .act { border-top: 1px solid var(--c-line); }
.mark { flex: none; display: grid; place-items: center; width: 36px; height: 36px; border-radius: 50%; background: var(--c-soft); color: var(--t-deep); } .money { background: var(--c-note); color: var(--t-warn); } .people { background: var(--c-ok); color: var(--t-good); } .gone { background: var(--c-no); color: var(--t-bad); }
.what { flex: 1; min-width: 0; } .what b, .what span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .what span { color: var(--t-dim); font-size: .92rem; }
.side { flex: none; text-align: right; } time { color: var(--t-dim); font-size: .88rem; white-space: nowrap; } .times { display: block; font-size: .88rem; font-weight: 700; color: var(--t-deep); } .times i { display: inline-block; font-style: normal; } .up { transform: rotate(180deg); }
ol { margin: 0 0 .5rem 48px; padding: .3rem .8rem; border-radius: .5rem; background: var(--c-soft); } ol li { display: flex; justify-content: space-between; gap: 1rem; padding: .25rem 0; font-size: .95rem; } ol span { overflow-wrap: anywhere; min-width: 0; }
</style>

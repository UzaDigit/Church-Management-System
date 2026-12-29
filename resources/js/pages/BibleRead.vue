<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, load, request, say, usePage } from '../store';
import { between, find, nameOf, passages, spread } from '../bible';
import Icon from '../components/Icon.vue';
import { copy } from '../share';
import { date, locale, t, today } from '../i18n';
/** Reading the Bible: one version, or two side by side. The text comes from public/bible, one file for each book, and stays on the phone once opened. */
const route = useRoute(); const router = useRouter();
const page = usePage('bible', { books: [], versions: [], mine: null });
const books = computed(() => spread(page.data.books)); const versions = computed(() => page.data.versions); const mine = computed(() => page.data.mine);
// ---- what the reader chose is remembered on this device
const saved = (() => { try { return JSON.parse(localStorage.getItem('kdtc-bible')) ?? {}; } catch { return {}; } })();
const my = reactive({ v: saved.v ?? null, w: saved.w ?? null, size: saved.size ?? 1, at: saved.at ?? null });
const keep = () => { try { localStorage.setItem('kdtc-bible', JSON.stringify(my)); } catch { /* private mode */ } };
const version = (key) => versions.value.find((x) => x.key === key);
const first = computed(() => version(my.v) ?? versions.value.find((x) => x.lang === locale.lang) ?? versions.value[0]);
const second = computed(() => (my.w && my.w !== first.value?.key ? version(my.w) : null));
// ---- where we are
const chapter = computed(() => Math.min(1189, Math.max(1, Number(route.params.chapter) || Number(my.at) || 930)));
const book = computed(() => books.value.find((b) => chapter.value <= b.to)); const number = computed(() => chapter.value - (book.value?.from ?? 1) + 1);
const heading = computed(() => book.value && `${nameOf(book.value)} ${number.value}`);
const go = (c, verse = null, day = route.query.day) => router.push({ name: 'bible-read', params: { chapter: c }, query: { ...(day ? { day } : {}), ...(verse ? { verse } : {}) } });
// ---- the text
const cache = {}; const text = ref([]); const problem = ref(''); const loading = ref(true); let turn = 0;
const fetchBook = (key, n) => (cache[`${key}/${n}`] ??= fetch(`/bible/${key}/${n}.json`).then((r) => { if (!r.ok) throw new Error(); return r.json(); }).catch((e) => { delete cache[`${key}/${n}`]; throw e; }));
const show = async () => {
    if (!page.ready || !book.value || !first.value) return;
    const me = ++turn; problem.value = ''; loading.value = true; picked.value = [];
    try {
        const all = await Promise.all([first.value, second.value].filter(Boolean).map((v) => fetchBook(v.key, book.value.i + 1)));
        if (me !== turn) return;
        text.value = all.map((b) => b[number.value - 1]); my.at = chapter.value; keep();
        await nextTick(); const v = route.query.verse && document.getElementById(`v${route.query.verse}`); if (v) v.scrollIntoView({ block: 'center' }); else window.scrollTo(0, 0);
    } catch { if (me === turn) problem.value = t('This chapter could not be opened. Check your internet and try again.', 'Sura hii haikufunguka. Kagua intaneti kisha jaribu tena.'); } finally { if (me === turn) loading.value = false; }
};
watch(() => [page.ready, chapter.value, first.value?.key, second.value?.key, route.query.verse], show, { immediate: true });
/** The same verses of a version, one after the other, for reading two side by side. */
const verses = (blocks) => { const out = []; let head = null; blocks?.forEach((b) => { if (b[0] === 'h' || b[0] === 'd') head = b[1]; else if (b[0] !== 'b') b.slice(1).forEach(([n, x]) => { if (n) { out.push({ n: String(n), text: x, head }); head = null; } else if (out.length) out.at(-1).text += ` ${x}`; }); }); return out; };
const rows = computed(() => { if (!second.value || text.value.length < 2) return []; const [a, b] = text.value.map(verses); const other = Object.fromEntries(b.map((x) => [x.n, x.text])); const have = new Set(a.map((x) => x.n)); return [...a.map((x) => ({ ...x, other: other[x.n] ?? '' })), ...b.filter((x) => !have.has(x.n)).map((x) => ({ n: x.n, text: '', other: x.text }))].sort((x, y) => parseInt(x.n) - parseInt(y.n)); });
// Which verse a piece without a number belongs to.
const single = computed(() => { let now = 0; return (text.value[0] ?? []).map((b) => (['h', 'd', 'b'].includes(b[0]) ? { k: b[0], text: b[1] } : { k: b[0], parts: b.slice(1).map(([n, x]) => { if (n) now = String(n); return { n: n ? String(n) : null, of: now, text: x }; }) })); });
// ---- verses that were pressed
const picked = ref([]); const press = (n) => { picked.value = picked.value.includes(n) ? picked.value.filter((x) => x !== n) : [...picked.value, n].sort((a, b) => a - b); };
const range = computed(() => { const out = []; picked.value.map(Number).forEach((n) => { const last = out.at(-1); if (last && last[1] === n - 1) last[1] = n; else out.push([n, n]); }); return out.map(([a, b]) => (a === b ? a : `${a}–${b}`)).join(', '); });
const quote = computed(() => { const all = verses(text.value[0]); return `“${picked.value.map((n) => all.find((x) => x.n === n)?.text.replace(/\s+/g, ' ').trim()).filter(Boolean).join(' ')}”\n${heading.value}:${range.value} (${first.value?.short})`; });
const take = async () => { await copy(quote.value, t('Copied', 'Imenakiliwa')); picked.value = []; };
// ---- the reading plan
const reads = computed(() => mine.value?.reads ?? {}); const planned = computed(() => !!mine.value && !mine.value.finished_on);
const day = computed(() => (planned.value && route.query.day ? route.query.day : null));
const portion = computed(() => { const list = planned.value ? mine.value.calendar[between(mine.value.started_on, day.value ?? today())] ?? [] : []; return day.value || list.includes(chapter.value) ? list : []; });
const left = computed(() => portion.value.filter((c) => !reads.value[c])); const busy = ref(false);
const done = async () => {
    const was = !!reads.value[chapter.value]; busy.value = true;
    try {
        const r = await api('PUT', 'bible/read', { chapters: [chapter.value], read: !was }); page.data.mine = r.mine; load().catch(() => {});
        if (r.finished) { router.push({ name: 'bible' }); return; }
        if (was) return;
        const next = portion.value.length ? left.value.find((c) => c > chapter.value) ?? left.value[0] : null;
        if (next) go(next); else if (portion.value.length) { say(t('You have read all the chapters of this day. Well done!', 'Umemaliza sura zote za siku hii. Hongera!')); router.push({ name: 'bible' }); } else if (chapter.value < 1189) go(chapter.value + 1);
    } catch (e) { say(e.message); } finally { busy.value = false; }
};
// ---- windows: books, versions, search
const open = ref(null); const testament = ref('new'); const choosing = ref(null);
const pickBook = () => { testament.value = book.value?.old ? 'old' : 'new'; choosing.value = null; open.value = 'books'; };
const q = ref(''); const found = ref(null); const searching = ref(false); const place = computed(() => find(q.value, books.value));
const search = async () => { if (place.value) { open.value = null; go(place.value.chapter, place.value.verse, null); return; } if (q.value.trim().length < 3) return; searching.value = true; try { found.value = await request('GET', `bible/search?v=${first.value.key}&q=${encodeURIComponent(q.value.trim())}`); } catch (e) { say(e.message); } finally { searching.value = false; } };
const ref_ = (r) => { const b = books.value.find((x) => r.chapter <= x.to); return `${nameOf(b)} ${r.chapter - b.from + 1}:${r.verse}`; };
const size = (n) => { my.size = Math.min(4, Math.max(0, my.size + n)); keep(); }; const SIZES = ['1.05rem', '1.2rem', '1.4rem', '1.65rem', '1.95rem'];
const setMain = (v) => { my.v = v.key; if (my.w === v.key) my.w = null; keep(); }; const setSecond = (v) => { my.w = v?.key ?? null; keep(); };
const keys = (e) => { if (open.value || e.target.closest('input, textarea, select')) return; if (e.key === 'ArrowRight' && chapter.value < 1189) go(chapter.value + 1); if (e.key === 'ArrowLeft' && chapter.value > 1) go(chapter.value - 1); };
onMounted(() => addEventListener('keydown', keys)); onBeforeUnmount(() => removeEventListener('keydown', keys));
</script>

<template>
    <div class="reader" :style="{ '--size': SIZES[my.size] }">
        <p v-if="page.problem" class="text-danger">{{ page.problem }}</p>
        <template v-if="book && first">
            <div class="tools" :class="{ both: second }"><button type="button" class="where" @click="pickBook">{{ heading }} <small>▾</small></button><button type="button" @click="open = 'versions'">{{ first.short }}<template v-if="second"> + {{ second.short }}</template> <small>▾</small></button><button type="button" class="round" :aria-label="t('Search the Bible', 'Tafuta kwenye Biblia')" @click="found = null; q = ''; open = 'search'"><Icon name="search" /></button><button type="button" class="round" :disabled="!my.size" :aria-label="t('Smaller letters', 'Herufi ndogo')" @click="size(-1)">A−</button><button type="button" class="round" :disabled="my.size === 4" :aria-label="t('Larger letters', 'Herufi kubwa')" @click="size(1)">A+</button></div>
            <p v-if="portion.length" class="plan">{{ day && day !== today() ? date(day) : t('Today’s reading', 'Usomaji wa leo') }}: {{ passages(portion, books).map((p) => p.text).join(', ') }}. <b>{{ left.length ? t(`${left.length} left`, `zimebaki ${left.length}`) : t('all read ✓', 'zote zimesomwa ✓') }}</b></p>

            <h1>{{ heading }}</h1>
            <p v-if="problem" class="text-danger">{{ problem }} <button type="button" class="btn btn-sm btn-outline-primary" @click="show">{{ t('Try again', 'Jaribu tena') }}</button></p>
            <article v-if="!second" class="text" :class="{ dim: loading }" :lang="first.lang"><template v-for="(b, i) in single" :key="i"><h2 v-if="b.k === 'h'">{{ b.text }}</h2><p v-else-if="b.k === 'd'" class="d">{{ b.text }}</p><div v-else-if="b.k === 'b'" class="gap"></div><p v-else :class="b.k"><span v-for="(s, k) in b.parts" :id="s.n ? `v${s.n}` : undefined" :key="k" class="v" :class="{ on: picked.includes(s.of), found: route.query.verse === s.of }" @click="press(s.of)"><sup v-if="s.n">{{ s.n }}</sup>{{ s.text }}</span></p></template></article>
            <div v-else class="two" :class="{ dim: loading }"><div class="names"><b>{{ first.name }}</b><b>{{ second.name }}</b></div><template v-for="r in rows" :key="r.n"><h2 v-if="r.head">{{ r.head }}</h2><div :id="`v${r.n}`" class="pair" :class="{ on: picked.includes(r.n), found: route.query.verse === r.n }" @click="press(r.n)"><p :lang="first.lang"><sup>{{ r.n }}</sup>{{ r.text || t('(not in this version)', '(haupo kwenye toleo hili)') }}</p><p :lang="second.lang"><sup>{{ r.n }}</sup>{{ r.other || t('(not in this version)', '(haupo kwenye toleo hili)') }}</p></div></template></div>

            <div class="end"><button v-if="planned" type="button" class="btn btn-lg" :class="reads[chapter] ? 'btn-gold' : 'btn-primary'" :disabled="busy" @click="done">{{ reads[chapter] ? '✓ ' + t('Read', 'Nimesoma') : t('I have read it, go on', 'Nimesoma, endelea') }}</button><RouterLink v-else-if="!mine" :to="{ name: 'bible' }" class="btn btn-outline-primary">{{ t('Read the whole Bible with a plan', 'Soma Biblia nzima kwa mpango') }}</RouterLink>
                <div class="turn"><button type="button" class="btn btn-outline-primary" :disabled="chapter === 1" @click="go(chapter - 1)">‹ {{ t('Before', 'Iliyopita') }}</button><button type="button" class="btn btn-outline-primary" :disabled="chapter === 1189" @click="go(chapter + 1)">{{ t('Next', 'Inayofuata') }} ›</button></div>
                <p v-for="v in [first, second].filter(Boolean)" :key="v.key" class="small text-secondary mb-0">{{ v.notice }} <a v-if="v.link" :href="v.link" target="_blank" rel="noopener">{{ t('Terms', 'Masharti') }}</a></p></div>

            <div v-if="picked.length" class="bar2" role="region" :aria-label="t('Chosen verses', 'Mistari iliyochaguliwa')"><b>{{ heading }}:{{ range }}</b><div><button type="button" class="btn btn-sm btn-gold" @click="take">{{ t('Copy', 'Nakili') }}</button><a class="btn btn-sm btn-gold" :href="`https://wa.me/?text=${encodeURIComponent(quote)}`" target="_blank" rel="noopener"><Icon name="whatsapp" class="me-1" />WhatsApp</a><button type="button" class="btn btn-sm btn-outline-light" @click="picked = []">{{ t('Close', 'Funga') }}</button></div></div>
        </template>

        <AppModal v-if="open === 'books'" :title="choosing ? nameOf(choosing) : t('Choose a book', 'Chagua kitabu')" @close="open = null"><template v-if="choosing"><button type="button" class="btn btn-link px-0 fw-bold" @click="choosing = null">‹ {{ t('All the books', 'Vitabu vyote') }}</button><div class="chips"><button v-for="n in choosing.chapters" :key="n" type="button" :class="{ now: choosing.from + n - 1 === chapter, on: reads[choosing.from + n - 1] }" @click="open = null; go(choosing.from + n - 1, null, null)">{{ n }}</button></div><p v-if="mine" class="small text-secondary mt-3 mb-0">{{ t('Gold: chapters you have read.', 'Dhahabu: sura ulizosoma.') }}</p></template>
            <template v-else><div class="tabs" role="group"><button type="button" :aria-pressed="testament === 'old'" @click="testament = 'old'">{{ t('Old Testament', 'Agano la Kale') }}</button><button type="button" :aria-pressed="testament === 'new'" @click="testament = 'new'">{{ t('New Testament', 'Agano Jipya') }}</button></div><div class="books"><button v-for="b in books.filter((x) => x.old === (testament === 'old'))" :key="b.i" type="button" :class="{ now: b === book }" @click="b.chapters === 1 ? (open = null, go(b.from, null, null)) : (choosing = b)">{{ nameOf(b) }}</button></div></template></AppModal>
        <AppModal v-if="open === 'versions'" :title="t('Choose the Bible', 'Chagua Biblia')" @close="open = null"><div class="d-grid gap-2"><button v-for="v in versions" :key="v.key" type="button" class="ver" :class="{ on: v.key === first.key }" :aria-pressed="v.key === first.key" @click="setMain(v)"><b>{{ v.name }}</b><small>{{ v.lang === 'sw' ? 'Kiswahili' : 'English' }} · {{ t(v.en, v.sw) }}</small></button></div>
            <div class="d-flex align-items-center gap-2 mt-3"><b class="me-auto">{{ t('Size of the letters', 'Ukubwa wa herufi') }}</b><button type="button" class="btn btn-outline-primary" :disabled="!my.size" @click="size(-1)">A−</button><button type="button" class="btn btn-outline-primary" :disabled="my.size === 4" @click="size(1)">A+</button></div><template v-if="versions.length > 1"><h2 class="h5 mt-4">{{ t('Read a second one beside it', 'Soma na nyingine pembeni') }}</h2><div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-sm" :class="second ? 'btn-outline-primary' : 'btn-primary'" @click="setSecond(null)">{{ t('No, one only', 'Hapana, moja tu') }}</button><button v-for="v in versions.filter((x) => x.key !== first.key)" :key="v.key" type="button" class="btn btn-sm" :class="second?.key === v.key ? 'btn-primary' : 'btn-outline-primary'" @click="setSecond(v)">{{ v.name }}</button></div></template><button type="button" class="btn btn-primary w-100 mt-4" @click="open = null">{{ t('Read', 'Soma') }}</button></AppModal>
        <AppModal v-if="open === 'search'" wide :title="t('Search the Bible', 'Tafuta kwenye Biblia')" @close="open = null"><form class="d-flex gap-2" @submit.prevent="search"><input v-model="q" type="search" class="form-control" :aria-label="t('Words or a place', 'Maneno au andiko')" :placeholder="t('love, or John 3:16', 'upendo, au Yohana 3:16')" autofocus><button class="btn btn-primary flex-shrink-0" :disabled="searching || (!place && q.trim().length < 3)">{{ place ? t('Open', 'Fungua') : t('Search', 'Tafuta') }}</button></form>
            <template v-if="found"><p class="mt-3 mb-2"><b>{{ t(`${found.count} verses in ${first.name}`, `Mistari ${found.count} kwenye ${first.name}`) }}</b><template v-if="found.count > found.rows.length"> {{ t(`The first ${found.rows.length} are shown. Add a word to find fewer.`, `Inaonyeshwa ${found.rows.length} ya kwanza. Ongeza neno upate michache.`) }}</template></p><button v-for="r in found.rows" :key="r.chapter + ':' + r.verse" type="button" class="hit" @click="open = null; go(r.chapter, r.verse, null)"><b>{{ ref_(r) }}</b><span>{{ r.text }}</span></button></template></AppModal>
    </div>
</template>

<style scoped>
.reader { max-width: 1080px; padding-bottom: 5rem; } .tools { position: sticky; top: var(--bar, 64px); z-index: 6; display: flex; gap: .4rem; padding: .5rem 0; background: var(--bs-body-bg); } .tools button { min-height: 44px; padding: 0 .85rem; border: 1px solid var(--c-line); border-radius: .6rem; background: var(--c-card); color: inherit; font-weight: 800; white-space: nowrap; } .tools .where { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; text-align: left; } .tools .round { padding: 0 .65rem; } .tools button:disabled { opacity: .4; }
@media (max-width: 479px) { .tools.both .round ~ .round { display: none; } }
.plan { margin: .4rem 0 0; padding: .6rem .9rem; border-radius: .6rem; background: var(--c-note); } h1 { margin: 1.2rem 0 .8rem; } .dim { opacity: .45; }
.text { max-width: 38em; font-size: var(--size); line-height: 1.65; } .text h2, .two h2 { font-size: 1.05em; margin: 1.5em 0 .5em; color: var(--t-act); line-height: 1.3; } .text p { margin: 0 0 .8em; } .d { font-style: italic; color: var(--t-dim); } .gap { height: .7em; } .text .q, .text .r, .text .l, .text .m { margin: 0; padding-left: 1.6em; text-indent: -.8em; } .text .r, .text .m { padding-left: 2.8em; }
sup { font-size: .62em; font-weight: 800; color: var(--t-act); margin-right: .3em; line-height: 0; text-indent: 0; } .v { cursor: pointer; } .v.on, .pair.on { background: var(--k-gold); color: var(--k-ink); } .v.on sup, .pair.on sup { color: inherit; } .found { box-shadow: inset 0 -.18em var(--k-gold); }
.two { font-size: var(--size); line-height: 1.55; } .names { display: none; } .pair { padding: .55rem .4rem; border-top: 1px solid var(--bs-border-color); cursor: pointer; } .pair p { margin: 0; } .pair p + p { margin-top: .35rem; color: var(--t-dim); } .pair.on p { color: inherit; } @media (min-width: 760px) { .pair, .names { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; } .pair p + p { margin: 0; color: inherit; } .names { padding: .3rem .4rem; font-size: 1rem; } }
.end { display: grid; gap: 1rem; max-width: 38em; margin-top: 2.2rem; } .turn { display: grid; grid-template-columns: 1fr 1fr; gap: .6rem; }
.bar2 { position: fixed; z-index: 1020; left: 0; right: 0; bottom: 0; display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: .6rem 1.2rem; padding: .9rem 1rem calc(.9rem + env(safe-area-inset-bottom)); background: var(--k-teal); color: var(--k-cream); } .bar2 > div { display: flex; gap: .5rem; } @media (max-width: 991px) { .bar2 { bottom: 60px; } }
.tabs { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; padding: 4px; border-radius: .7rem; background: var(--c-soft); margin-bottom: .9rem; } .tabs button { min-height: 42px; border: 0; border-radius: .5rem; background: none; color: inherit; font-weight: 800; } .tabs [aria-pressed='true'] { background: var(--k-gold); color: var(--k-ink); }
.books { display: grid; grid-template-columns: 1fr 1fr; gap: .4rem; } @media (min-width: 480px) { .books { grid-template-columns: repeat(3, 1fr); } } .books button, .ver, .hit { min-height: 46px; padding: .45rem .8rem; border: 1px solid var(--c-line); border-radius: .5rem; background: var(--c-card); color: inherit; text-align: left; line-height: 1.2; font-weight: 600; } .now { box-shadow: inset 0 0 0 2px var(--t-act); }
.chips { display: grid; grid-template-columns: repeat(auto-fill, minmax(52px, 1fr)); gap: .4rem; } .chips button { min-height: 48px; border: 1px solid var(--c-line); border-radius: .45rem; background: none; color: inherit; font-weight: 800; } .chips .on { background: var(--k-gold); color: var(--k-ink); }
.ver b, .ver small { display: block; } .ver small { font-weight: 400; color: var(--t-dim); margin-top: .15rem; } .ver.on { box-shadow: inset 0 0 0 3px var(--k-gold); } .hit { display: block; width: 100%; margin-top: .5rem; } .hit b { display: block; color: var(--t-act); } .hit span { font-weight: 400; line-height: 1.4; }
</style>

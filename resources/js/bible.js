import { t } from './i18n';
/** Chapters are numbered 1 to 1189 through the 66 books (config/bible.php). */
export const spread = (books) => { let n = 0; return books.map((b, i) => { const from = n + 1; n += b.chapters; return { ...b, i, from, to: n, old: i < 39 }; }); };
export const nameOf = (b) => t(b.en, b.sw);
/** 12,13,14 → "Genesis 12–14" */
export const passages = (chapters, books) => {
    const out = [];
    for (const c of [...chapters].sort((a, b) => a - b)) { const b = books.find((x) => c <= x.to); const last = out.at(-1); if (last && last.book === b && last.end === c - 1) last.end = c; else out.push({ book: b, start: c, end: c }); }
    return out.map((p) => ({ ...p, text: `${nameOf(p.book)} ${p.start - p.book.from + 1}${p.end > p.start ? '–' + (p.end - p.book.from + 1) : ''}`, chapters: Array.from({ length: p.end - p.start + 1 }, (_, i) => p.start + i) }));
};
export const STATE = { none: ['b-plain', () => t('No calendar', 'Hana kalenda')], on_time: ['b-ok', () => t('On time', 'Anaenda vizuri')], behind: ['b-wait', () => t('Behind', 'Amechelewa')], stopped: ['b-no', () => t('Stopped', 'Amesimama')], finished: ['b-ok', () => t('Finished', 'Amemaliza')] };
export const later = (day, n) => { const d = new Date(`${day}T12:00:00Z`); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
export const between = (a, b) => Math.round((new Date(`${b}T12:00:00Z`) - new Date(`${a}T12:00:00Z`)) / 864e5);
const plain = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9: ]/g, ' ').replace(/\s+/g, ' ').trim();
/** "Yohana 3:16", "1 kor 13", "John 3" → { chapter: 1000, verse: '16' }, or null when it is not a place in the Bible. The beginning of a name is enough, also without "Wa": 1 Kor for 1 Wakorintho. */
export const find = (words, books) => {
    const m = plain(words ?? '').match(/^((?:[123] )?[a-z][a-z ]*?) ?(\d+)(?: ?: ?(\d+)| (\d+))?/); if (!m) return null;
    const names = (b) => [b.sw, b.en, b.sw.replace(/Wa(?=[a-z])/, '')].map(plain);
    const b = books.find((x) => names(x).includes(m[1])) ?? (m[1].length > 2 ? books.find((x) => names(x).some((n) => n.startsWith(m[1]))) : null);
    const n = Number(m[2]); return b && n >= 1 && n <= b.chapters ? { chapter: b.from + n - 1, verse: m[3] ?? m[4] ?? null } : null;
};

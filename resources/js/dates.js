import { ref } from 'vue';
import { date, t, today } from './i18n';
/**
 * The dates a page is filtered by, chosen with components/DateRange.vue: { unit, off, from, to }.
 * unit: all, day, week, month, quarter, half, year or custom. off: how many of them back (-1 is the one before this one). Weeks begin on Monday.
 */
const LENGTH = { month: 1, quarter: 3, half: 6, year: 12 };
const iso = (d) => d.toISOString().slice(0, 10);
const utc = (y, m, d) => new Date(Date.UTC(y, m, d));

/** past: never beyond today, for pages that compare with the time before. */
export function make(unit, off = 0, past = false) {
    if (unit === 'all') return { unit, off: 0, from: '', to: '' };
    const [y, m, d] = today().split('-').map(Number); let from; let to;
    if (unit === 'day') { from = utc(y, m - 1, d + off); to = from; }
    else if (unit === 'week') { const back = (utc(y, m - 1, d).getUTCDay() + 6) % 7; from = utc(y, m - 1, d - back + off * 7); to = utc(y, m - 1, d - back + off * 7 + 6); }
    else { const n = LENGTH[unit]; const first = Math.floor((m - 1) / n) * n + off * n; from = utc(y, first, 1); to = utc(y, first + n, 0); }
    const end = iso(to);
    return { unit, off, from: iso(from), to: past && end > today() ? today() : end };
}
export const custom = (from, to) => ({ unit: 'custom', off: 0, from, to });
export const useDates = (unit = 'all', off = 0, past = false) => ref(make(unit, off, past));
/** Whether a day (or a time that begins with one) is inside. */
export const inside = (r, day) => !r.from || (!!day && day.slice(0, 10) >= r.from && day.slice(0, 10) <= r.to);
/** For an address: from=…&to=…, or nothing for all the dates. */
export const asQuery = (r) => (r.from ? `from=${r.from}&to=${r.to}` : '');
export const inWords = (r) => (!r.from ? t('All dates', 'Tarehe zote') : r.from === r.to ? date(r.from) : `${date(r.from)} – ${date(r.to)}`);

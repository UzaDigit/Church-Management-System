import { computed, ref, watch } from 'vue';
import { date, monthShort, t, today } from './i18n';

const LENGTH = { month: 1, quarter: 3, half: 6, year: 12 };
const mm = (n) => monthShort(`2000-${String(n).padStart(2, '0')}`);

// Weeks begin on Monday and are numbered as on a calendar (ISO): week 1 is the one with 4 January. The same as FinancialStatement::period.
const iso = (t0) => new Date(t0).toISOString().slice(0, 10); const DAY = 864e5;
const monday = (t0) => t0 - ((new Date(t0).getUTCDay() + 6) % 7) * DAY;
export const weekDays = (y, n) => { const a = monday(Date.UTC(y, 0, 4)) + (n - 1) * 7 * DAY; return [iso(a), iso(a + 6 * DAY)]; };
const weeksIn = (y) => Math.round((monday(Date.UTC(y + 1, 0, 4)) - monday(Date.UTC(y, 0, 4))) / (7 * DAY));
export const weekOf = (day) => { const m = monday(Date.parse(`${day}T00:00:00Z`)); const y = new Date(m + 3 * DAY).getUTCFullYear(); return { year: y, number: Math.round((m - monday(Date.UTC(y, 0, 4))) / (7 * DAY)) + 1 }; };

export function periodName(k, y, n) {
    if (k === 'week') { const [a, b] = weekDays(y, n); return `${t('Week of', 'Wiki ya')} ${date(a)} – ${date(b)}`; }
    if (k === 'month') return date(`${y}-${String(n).padStart(2, '0')}-01`, true);
    if (k === 'quarter') return `${t('Quarter', 'Robo ya')} ${n}, ${y}`;
    if (k === 'half') return `${n === 1 ? t('First half of', 'Nusu ya kwanza ya') : t('Second half of', 'Nusu ya pili ya')} ${y}`;
    return `${t('Year', 'Mwaka')} ${y}`;
}

/** The name of a KDTC report: { type, year, number }. */
export const reportTitle = (d) => (d.type === 'year' ? `${t('Annual Report', 'Ripoti ya Mwaka')} ${d.year}` : `${t('Report', 'Ripoti')}: ${periodName(d.type, d.year, d.number)}`);

/** The chosen week, month, quarter, half year or year, with everything PeriodPicker.vue needs. */
export function usePeriod(start) {
    const [year0, month0] = today().split('-').map(Number);
    const type = ref(start); const year = ref(year0); const number = ref(1);
    // The one we are in now, or the first of another year. A week may belong to the year beside it.
    const now = (k, y) => { if (k === 'week') { const w = weekOf(today()); if (y === year0 || y === w.year) [year.value, number.value] = [w.year, w.number]; else number.value = 1; } else number.value = y === year0 ? Math.ceil(month0 / LENGTH[k]) : 1; };
    now(start, year0);
    const choose = (k) => { type.value = k; now(k, year.value); };
    const last = (y) => (type.value === 'week' ? weeksIn(y) : 12 / LENGTH[type.value]);
    const move = (step) => {
        let n = number.value + step;
        if (n < 1) { year.value -= 1; n = last(year.value); } else if (n > last(year.value)) { year.value += 1; n = 1; }
        number.value = n;
    };
    const brief = (d) => date(d).replace(/ \d{4}$/, '');
    const choices = computed(() => Array.from({ length: last(year.value) }, (_, i) => { if (type.value === 'week') { const [a, b] = weekDays(year.value, i + 1); return { value: i + 1, label: `${brief(a)} – ${brief(b)}` }; } const l = LENGTH[type.value]; return { value: i + 1, label: l === 1 ? mm(i + 1) : `${i + 1} (${mm(i * l + 1)}–${mm((i + 1) * l)})` }; }));
    watch(year, (y) => { if (number.value > last(y)) number.value = last(y); });   // week 53 of a year with 52
    const years = computed(() => { const top = Math.max(year0, year.value); return Array.from({ length: top - Math.min(2023, year.value) + 1 }, (_, i) => top - i); });
    const query = computed(() => `type=${type.value}&year=${year.value}&number=${number.value}`);
    return { type, year, number, choose, move, choices, years, query, onChange: (f) => watch(query, f) };
}

/** Prints with a clear file name for "Save as PDF". */
export function printAs(name) {
    const old = document.title;
    document.title = name;
    window.print();
    document.title = old;
}

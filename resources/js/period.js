import { computed, ref, watch } from 'vue';
import { date, monthShort, t, today } from './i18n';

const LENGTH = { month: 1, quarter: 3, half: 6, year: 12 };
const mm = (n) => monthShort(`2000-${String(n).padStart(2, '0')}`);

export function periodName(k, y, n) {
    if (k === 'month') return date(`${y}-${String(n).padStart(2, '0')}-01`, true);
    if (k === 'quarter') return `${t('Quarter', 'Robo ya')} ${n}, ${y}`;
    if (k === 'half') return `${n === 1 ? t('First half of', 'Nusu ya kwanza ya') : t('Second half of', 'Nusu ya pili ya')} ${y}`;
    return `${t('Year', 'Mwaka')} ${y}`;
}

/** The name of a KDTC report: { type, year, number }. */
export const reportTitle = (d) => (d.type === 'year' ? `${t('Annual Report', 'Ripoti ya Mwaka')} ${d.year}` : `${t('Report', 'Ripoti')}: ${periodName(d.type, d.year, d.number)}`);

/** The chosen month, quarter, half year or year, with everything PeriodPicker.vue needs. */
export function usePeriod(start) {
    const [year0, month0] = today().split('-').map(Number);
    const type = ref(start); const year = ref(year0); const number = ref(Math.ceil(month0 / LENGTH[start]));
    const choose = (k) => { type.value = k; number.value = year.value === year0 ? Math.ceil(month0 / LENGTH[k]) : 1; };
    const move = (step) => {
        const last = 12 / LENGTH[type.value];
        let n = number.value + step;
        if (n < 1) { year.value -= 1; n = last; } else if (n > last) { year.value += 1; n = 1; }
        number.value = n;
    };
    const choices = computed(() => Array.from({ length: 12 / LENGTH[type.value] }, (_, i) => { const l = LENGTH[type.value]; return { value: i + 1, label: l === 1 ? mm(i + 1) : `${i + 1} (${mm(i * l + 1)}–${mm((i + 1) * l)})` }; }));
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

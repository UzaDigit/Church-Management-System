import { clock, dayName, t } from './i18n';

/** Office hours: 'week' has seven places, Sunday first; each is null (closed) or ['08:00', '17:00']. Shown from Monday. */
export const ORDER = [1, 2, 3, 4, 5, 6, 0];
/** Days that follow each other with the same hours become one line: "Monday to Friday". */
export const hourLines = (week) => {
    const lines = [];
    for (const d of ORDER) {
        const h = week?.[d]; const last = lines.at(-1);
        if (h && last && last.key === h.join() && last.next === d) { last.to = d; last.next = (d + 1) % 7; } else if (h) lines.push({ key: h.join(), from: d, to: d, next: (d + 1) % 7, h });
    }
    return lines.map((l) => ({ days: l.from === l.to ? dayName(l.from) : ORDER.indexOf(l.to) - ORDER.indexOf(l.from) === 6 ? t('Every day', 'Kila siku') : `${dayName(l.from)} ${t('to', 'hadi')} ${dayName(l.to)}`, time: `${clock(l.h[0])} – ${clock(l.h[1])}` }));
};
/** Is the office open at this moment, by the time in Tanzania? */
export const openNow = (week, ms) => {
    const at = new Date(ms + 3 * 36e5); const h = week?.[at.getUTCDay()]; const now = at.toISOString().slice(11, 16);
    return !!h && h[0] <= now && now < h[1];
};
/** Every half hour of the day, to choose from. */
export const TIMES = Array.from({ length: 48 }, (_, i) => `${String(Math.floor(i / 2)).padStart(2, '0')}:${i % 2 ? '30' : '00'}`);

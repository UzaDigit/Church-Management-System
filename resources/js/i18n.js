import { reactive } from 'vue';

const saved = (() => { try { return localStorage.getItem('kdtc-lang'); } catch { return null; } })();
export const locale = reactive({ lang: saved === 'en' ? 'en' : 'sw' });

export function setLang(lang) {
    locale.lang = lang;
    document.documentElement.lang = lang;
    try { localStorage.setItem('kdtc-lang', lang); } catch { /* private mode */ }
}

/** t('English', 'Kiswahili') */
export const t = (en, sw) => (locale.lang === 'sw' ? sw : en);

/** Reads name_sw / name_en style fields. */
export const tr = (row, field = 'name') => (row ? row[`${field}_${locale.lang}`] ?? row[`${field}_sw`] ?? '' : '');

/** A class: its name in English, or the usual one when it has none. */
export const named = (c, field = 'name') => t(c?.[`${field}_en`] || c?.[field], c?.[field]) ?? '';

const MONTHS = {
    sw: ['Januari', 'Februari', 'Machi', 'Aprili', 'Mei', 'Juni', 'Julai', 'Agosti', 'Septemba', 'Oktoba', 'Novemba', 'Desemba'],
    en: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
};
const DAYS = {
    sw: ['Jumapili', 'Jumatatu', 'Jumanne', 'Jumatano', 'Alhamisi', 'Ijumaa', 'Jumamosi'],
    en: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
};
export const dayName = (n) => DAYS[locale.lang][n];
export const monthShort = (ym) => MONTHS[locale.lang][Number(ym.slice(5, 7)) - 1].slice(0, 3);

/** A class or lesson whose day is not chosen yet (StudyClass::LATER). */
export const undated = (x) => (x.held_on ?? x.starts_on ?? '') >= '2099';
export function date(value, monthOnly = false) {
    if (!value) return '–';
    if (value >= '2099') return t('to be announced', 'itatangazwa');
    const [y, m, d] = value.slice(0, 10).split('-').map(Number);
    return monthOnly ? `${MONTHS[locale.lang][m - 1]} ${y}` : `${d} ${MONTHS[locale.lang][m - 1].slice(0, 3)} ${y}`;
}
/** 210 minutes in words. */
export function lasts(min) {
    const h = Math.floor(min / 60); const m = min % 60;
    return t([h && `${h} h`, m && `${m} min`].filter(Boolean).join(' '), [h && `saa ${h}`, m && `dakika ${m}`].filter(Boolean).join(' na '));
}
/** From when to when: '19:00' and 210 minutes are "7:00 PM – 10:30 PM". Without a length only the beginning. */
export const plus = (time, min) => { const [h, m] = time.split(':').map(Number); const x = (h * 60 + m + min) % 1440; return `${String(Math.floor(x / 60)).padStart(2, '0')}:${String(x % 60).padStart(2, '0')}`; };
export const span = (time, min) => (min ? `${clock(time)} – ${clock(plus(time, min)).replace(/^saa /, '')}` : clock(time));
/** A day some days later. */
export const later = (value, days) => { const d = new Date(`${value}T12:00:00Z`); d.setUTCDate(d.getUTCDate() + days); return d.toISOString().slice(0, 10); };
export function weekday(value) {
    const [y, m, d] = value.split('-').map(Number);
    return dayName(new Date(y, m - 1, d).getDay());
}
/** 16:30 is "4:30 PM" in English and "saa 10:30 jioni" in Swahili, which counts hours from six. */
export function clock(value) {
    if (!value) return '';
    const [h, min] = value.split(':').map(Number);
    const mm = String(min).padStart(2, '0');
    if (locale.lang === 'en') return `${h % 12 || 12}:${mm} ${h < 12 ? 'AM' : 'PM'}`;
    const part = h >= 5 && h < 12 ? 'asubuhi' : h >= 12 && h < 16 ? 'mchana' : h >= 16 && h < 19 ? 'jioni' : 'usiku';
    return `saa ${(h + 6) % 12 || 12}:${mm} ${part}`;
}
export const money = (n) => `TZS ${Number(n || 0).toLocaleString('en-US')}`;
export const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
/** '2026-12-27 20:20' from the server as a date and a time of day. */
export const moment = (at) => (at ? `${date(at.slice(0, 10))} · ${clock(at.slice(11, 16))}` : '');

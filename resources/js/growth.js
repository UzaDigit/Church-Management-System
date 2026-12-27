import { t, tr } from './i18n';

/** Below 3 needs help, 3 to 3.9 is growing, 4 and above is strong. The same limits as app/Services/GrowthAnalysis.php. */
export const level = (v) => (v < 3 ? 'low' : v < 4 ? 'mid' : 'strong');
export const LEVELS = { low: ['b-no', () => t('Needs help', 'Inahitaji msaada')], mid: ['b-wait', () => t('Growing', 'Inakua')], strong: ['b-ok', () => t('Strong', 'Imara')] };
export const LEVEL_COLORS = { low: 'var(--g-low)', mid: 'var(--g-out)', strong: 'var(--g-in)' };
export const overall = (areas) => { const v = Object.values(areas ?? {}).filter(Boolean); return v.length ? Math.round((v.reduce((a, b) => a + b, 0) / v.length) * 10) / 10 : null; };
/** Areas from the lowest up, with their names: [{ key, name, value }] */
export const ranked = (areas, list) => list.filter((a) => areas?.[a.key]).map((a) => ({ key: a.key, name: tr(a), value: areas[a.key] })).sort((a, b) => a.value - b.value);
export const lang = (x) => (x ? x[t('en', 'sw')] : null);

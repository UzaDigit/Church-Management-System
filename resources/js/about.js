import { store } from './store';
import { t } from './i18n';
/** Answers about a member; the questions are in config/about.php. */
export const questions = () => store.state.public.about;
export const blank = (from = {}) => Object.fromEntries(Object.entries(questions()).map(([k, q]) => [k, from?.[k] ?? (q.many ? [] : null)]));
/** Empty text and numbers go as nothing. */
export const tidy = (data) => { for (const k in questions()) if (data[k] === '') data[k] = null; };
export const word = (key, value) => { const o = questions()[key].options?.[value]; return o ? t(o[1], o[0]) : value; };
export const answer = (key, d) => { const v = d?.[key]; if (v === null || v === undefined || v === '' || (Array.isArray(v) && !v.length)) return ''; return Array.isArray(v) ? v.map((x) => word(key, x)).join(', ') : String(word(key, v)); };

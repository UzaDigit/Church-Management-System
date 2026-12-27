import { store } from './store';
import { date, t } from './i18n';
/** Answers about a member; the questions are in config/about.php. */
export const questions = () => store.state.public.about;
export const blank = (from = {}) => Object.fromEntries(Object.entries(questions()).filter(([, q]) => !q.apart && !q.place).map(([k, q]) => [k, from?.[k] ?? (q.many ? [] : null)]));
export const place = (from = {}) => ({ district: from?.district ?? null, ward: from?.ward ?? null, street: from?.street ?? null });
/** Empty text and numbers go as nothing. */
export const tidy = (data) => { for (const k in questions()) if (data[k] === '') data[k] = null; };
export const word = (key, value) => { const o = questions()[key].options?.[value]; return o ? t(o[1], o[0]) : value; };
export const answer = (key, d) => { const v = d?.[key]; if (v === null || v === undefined || v === '' || (Array.isArray(v) && !v.length)) return ''; if (key === 'saved_when') return v.length === 7 ? date(v + '-01', true) : v; return Array.isArray(v) ? v.map((x) => word(key, x)).join(', ') : String(word(key, v)); };

import { KINDS } from './labels';
import { t } from './i18n';
/** How a teaching is named and what its button says, on the public page and in the app. */
export const KIND_ICON = { video: 'play', audio: 'listen', document: 'file', book: 'book', link: 'link' };
export const doing = (kind) => ({ video: t('Watch', 'Tazama'), audio: t('Listen', 'Sikiliza') })[kind] ?? t('Read', 'Soma');
/** The name a phone or WhatsApp gives a file, such as "AUD 20250814 WA0079", says nothing. */
export const isFileName = (s) => /^(aud|vid|img|doc|ptt|rec|whatsapp \w+)[\s_-]*\d{4}/i.test(s ?? '');
export const titleOf = (r, series = null) => (!isFileName(r.title) ? r.title : series ? t(`${series.title}: part ${r.part}`, `${series.title}: sehemu ya ${r.part}`) : r.description?.split('\n')[0].slice(0, 90) || KINDS[r.kind]());
export const lessons = (n) => t(n === 1 ? '1 lesson' : `${n} lessons`, n === 1 ? 'Somo 1' : `Masomo ${n}`);

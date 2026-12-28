import { locale, t } from './i18n';
const names = {};
const country = (code) => { try { return (names[locale.lang] ??= new Intl.DisplayNames([locale.lang === 'sw' ? 'sw' : 'en'], { type: 'region' })).of(code); } catch { return code; } };
/** "Mbeya, Tanzania" from what the server knows about an internet address. */
export const place = (r) => (r?.country ? [r.city, r.city ? null : r.region, country(r.country)].filter(Boolean).join(', ') : t('Place not known', 'Mahali hapajulikani'));

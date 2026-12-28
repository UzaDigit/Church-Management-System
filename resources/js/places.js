import { locale, t } from './i18n';
const names = {};
const country = (code) => { try { return (names[locale.lang] ??= new Intl.DisplayNames([locale.lang === 'sw' ? 'sw' : 'en'], { type: 'region' })).of(code); } catch { return code; } };
const gps = (g) => { const at = [g.town, g.region && g.region !== g.town ? g.region : null, g.country && g.country !== 'TZ' ? country(g.country) : null].filter(Boolean).join(', '); return !g.town ? `${g.lat}, ${g.lng}` : g.km > 5 ? t(`${at} (${g.km} km away)`, `${at} (umbali wa km ${g.km})`) : at; };
export const map = (r) => (r?.gps ? `https://www.google.com/maps?q=${r.gps.lat},${r.gps.lng}&z=13` : null);
/** "Mbeya, Tanzania" from what the server knows about an internet address. */
export const place = (r) => (r?.gps ? gps(r.gps) : r?.country ? [r.city, r.city ? null : r.region, country(r.country)].filter(Boolean).join(', ') : t('Place not known', 'Mahali hapajulikani'));

/** Asks the phone where it is. The phone asks its owner first, and may say no. */
export const canPlace = () => 'geolocation' in navigator;
export const where = () => new Promise((ok, bad) => navigator.geolocation.getCurrentPosition((p) => ok({ lat: p.coords.latitude, lng: p.coords.longitude }), (e) => bad(new Error(e.code === 1
    ? t('Your phone did not allow it. Press the sign beside the address of the page, choose Permissions, and allow Location. Then try again.', 'Simu yako haikuruhusu. Bonyeza alama iliyo pembeni ya anwani ya ukurasa, chagua Ruhusa (Permissions), kisha ruhusu Mahali (Location). Ujaribu tena.')
    : t('Your phone could not find its place. Turn on Location (GPS) in the settings of the phone, then try again.', 'Simu yako haikupata mahali. Washa Mahali (GPS) kwenye mipangilio ya simu, kisha ujaribu tena.'))), { enableHighAccuracy: true, timeout: 20000, maximumAge: 600000 }));

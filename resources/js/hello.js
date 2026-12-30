import { serverNow } from './store';
import { t } from './i18n';
/** The greeting for the time of day in Tanzania. */
export const hello = () => { const h = Number(new Date(serverNow()).toLocaleTimeString('en-GB', { timeZone: 'Africa/Dar_es_Salaam', hour: '2-digit' }).slice(0, 2)); return h < 12 ? t('Good morning', 'Habari za asubuhi') : h < 16 ? t('Good afternoon', 'Habari za mchana') : t('Good evening', 'Habari za jioni'); };
/** What someone is called: the first name, with a title such as Eng. or Dr. before it. */
export const called = (name) => { const w = (name ?? '').trim().split(/\s+/); return w.slice(0, w[0]?.endsWith('.') && w[1] ? 2 : 1).join(' '); };

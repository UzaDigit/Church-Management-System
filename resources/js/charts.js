import { monthShort, t } from './i18n';

// Checked for colour-blind readers on the card background; in and out keep their colour everywhere.
export const IN = 'var(--g-in)';
export const OUT = 'var(--g-out)';
export const MONEY = () => [{ name: t('In', 'Mapato'), color: IN }, { name: t('Out', 'Matumizi'), color: OUT }];
export const moneyRows = (months) => months.map((m) => ({ label: monthShort(m.month) + (months.length > 12 ? ' ' + m.month.slice(2, 4) : ''), title: `${monthShort(m.month)} ${m.month.slice(0, 4)}`, values: [m.in, m.out] }));
export const signed = (n) => (n < 0 ? `(${Math.abs(n).toLocaleString('en-US')})` : n.toLocaleString('en-US'));
export const short = (n) => (n >= 1e9 ? `${+(n / 1e9).toFixed(1)}B` : n >= 1e6 ? `${+(n / 1e6).toFixed(1)}M` : n >= 1e3 ? `${+(n / 1e3).toFixed(1)}K` : String(n));

import { computed } from 'vue';
import { can, me, store } from './store';
import { chat } from './chat';
import { t } from './i18n';
/**
 * The menu of the app: every page this person may open, in groups, in two parts: their own, and leadership.
 * A page belongs to exactly one group; the account pages are under the person's name at the foot of the menu,
 * and the notices are opened with the bell at the top, never from the menu.
 */
const count = (rows, test) => rows?.filter(test).length ?? 0;
const page = (show, to, label, n = 0, short = null) => show && { to, label, n: Number(n) || 0, short: short ?? label };
export function useMenu() {
    const unread = computed(() => count(store.state.notices, (n) => !n.read));
    const groups = computed(() => {
        const c = can.value; const s = store.state; const k = s.counts ?? {}; const deep = c.analytics?.length > 1;
        const care = (show) => page(show, 'care', t('Member care', 'Ufuatiliaji'), k.care);
        return [
            { key: 'start', label: t('Start', 'Mwanzo'), items: [page(true, 'home', t('Home', 'Nyumbani')), page(true, 'chat', t('Chat', 'Mazungumzo'), chat.badge), page(true, 'activities', t('Events calendar', 'Kalenda ya matukio'), 0, t('Calendar', 'Kalenda')), page(true, 'tasks', t('My tasks', 'Kazi zangu'), k.tasks, t('Tasks', 'Kazi')), care(!c.care && k.care),
                page(s.to_sign > 0, 'sign-reports', t('Reports to sign', 'Ripoti za kusaini'), s.to_sign), page(s.shared_reports?.n, 'shared-reports', t('Reports shared with me', 'Ripoti nilizoshirikishwa'), s.shared_reports?.fresh)] },
            { key: 'faith', label: t('My spiritual growth', 'Ukuaji wangu'), items: [page(true, 'journey', t('Short journey of salvation', 'Safari Fupi ya Wokovu'), 0, t('Journey', 'Safari')), page(true, 'bible', t('Bible reading', 'Kusoma Biblia'), k.bible), page(true, 'classes', t('Classes', 'Madarasa'), k.classes), page(true, 'library', t('Library', 'Maktaba')), page(true, 'growth', t('Spiritual growth', 'Ukuaji wa kiroho'), k.growth), page(true, 'calling', t('My calling', 'Wito wangu')), page(c.analytics?.length === 1, 'reports', t('My analytics', 'Takwimu zangu'))] },
            { key: 'family', label: t('KDTC family', 'Familia ya KDTC'), items: [page(true, 'prayer', t('Prayer requests', 'Maombi')), page(true, 'testimonies', t('Testimonies', 'Shuhuda'), c.testimonies ? count(s.testimonies, (x) => x.status === 'pending') : 0), page(true, 'my-contributions', t('My contributions', 'Michango yangu'), 0, t('Giving', 'Michango'))] },
            { lead: true, key: 'daily', label: t('Daily work', 'Kazi za kila siku'), items: [page(c.admin, 'overview', t('Overview', 'Muhtasari')), page(c.attendance, 'attendance', t('Attendance', 'Mahudhurio'), k.attendance), care(c.care)] },
            { lead: true, key: 'people', label: t('People', 'Watu'), items: [page(c.members, 'members', t('Members', 'Wanachama'), count(s.members, (u) => u.status === 'pending')), page(c.admin || c.department, 'departments', c.admin ? t('Departments', 'Idara') : t('My department', 'Idara yangu'), 0, t('Department', 'Idara')), page(c.centre, 'my-centre', c.admin ? t('Partner centres', 'Vituo vya washirika') : t('My centre', 'Kituo changu'), 0, t('Centre', 'Kituo')), page(c.admin, 'logins', t('Where members log in', 'Wanapoingilia wanachama'), 0, t('Log ins', 'Kuingia')), page(c.admin, 'chat-admin', t('Chat groups and safety', 'Vikundi na usalama wa mazungumzo'), k.chat_reports, t('Chat groups', 'Vikundi')), page(c.admin, 'leadership', t('Leadership and permissions', 'Uongozi na ruhusa')), page(c.admin, 'certificates', t('Certificates', 'Vyeti')), page(c.admin, 'partners', t('Churches and organisations', 'Makanisa na taasisi'), k.partners)] },
            { lead: true, key: 'money', label: t('Money and property', 'Fedha na mali'), items: [page(c.seeFinance, 'finance', t('All contributions', 'Michango yote'), s.pending_contributions?.length, t('Finance', 'Fedha')), page(c.seeFinance, 'accounts', t('Accounts: bank and mobile', 'Akaunti: benki na simu'), 0, t('Accounts', 'Akaunti')), page(c.staff, 'expenses', t('Expenses', 'Matumizi'), count(s.expenses, (e) => e.can_approve || e.can_pay)), page(c.staff, 'projects', t('Projects', 'Miradi')), page(c.staff, 'budget', t('Budget', 'Bajeti')), page(c.staff || c.assets, 'assets', t('Property', 'Mali za KDTC'))] },
            { lead: true, key: 'reports', label: t('Reports and analysis', 'Ripoti na uchambuzi'), items: [page(c.seeReport, 'kdtc-report', t('KDTC report', 'Ripoti ya KDTC')), page(c.department && (c.admin || me.value?.department_id), 'department-report', c.admin ? t('Department reports', 'Ripoti za idara') : t('My department’s report', 'Ripoti ya idara yangu')), page(c.seeFinance, 'statement', t('Financial reports', 'Ripoti za fedha')), page(deep, 'reports', t('Advanced analytics', 'Uchambuzi wa kina'), 0, t('Analytics', 'Uchambuzi')), page(c.bible, 'bible-report', t('Bible reading report', 'Ripoti ya kusoma Biblia')), page(c.admin, 'growth-analysis', t('Growth analysis', 'Uchambuzi wa ukuaji')), page(c.giftings, 'giftings', t('Members’ giftings', 'Vipawa vya wanachama'))] },
            { lead: true, key: 'settings', label: t('Settings', 'Mipangilio'), items: [page(c.admin, 'setup', t('System setup', 'Mipangilio ya mfumo')), page(c.admin, 'site', t('Website and policies', 'Tovuti na sera')), page(c.admin, 'journey-words', t('Words of the short journey', 'Maneno ya Safari Fupi')), page(c.admin, 'emails', t('Email notifications', 'Taarifa za barua pepe')), page(c.admin, 'automation', t('Automatic work and backups', 'Kazi za kujiendesha na akiba')), page(c.admin, 'records', t('All records', 'Rekodi zote'))] },
        ].map((g) => ({ ...g, items: g.items.filter(Boolean) })).filter((g) => g.items.length).map((g) => ({ ...g, n: g.items.reduce((sum, i) => sum + i.n, 0) }));
    });
    const pages = computed(() => [...groups.value.flatMap((g) => g.items), page(true, 'notices', t('Notices', 'Taarifa')), page(true, 'profile', t('My profile', 'Wasifu wangu')), page(true, 'guide', t('User guide', 'Mwongozo wa matumizi'))]);
    return { groups, pages, unread };
}

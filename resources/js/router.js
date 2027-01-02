import { createRouter, createWebHistory } from 'vue-router';
import { store } from './store';
import { bring } from './fit';
import Landing from './pages/Landing.vue';
import Login from './pages/Login.vue';
import MemberLayout from './layouts/MemberLayout.vue';

const page = (path, name, component, needs) => ({ path, name, component, meta: { needs } });

// The public page starts at the top when it is refreshed. Its address may still name a part or a shared class, and the place kept by the browser is wrong until every part has loaded.
if (performance.getEntriesByType('navigation')[0]?.type === 'reload' && location.pathname === '/') history.replaceState(null, '', '/');

const router = createRouter({
    history: createWebHistory(),
    // The parts of the public page come with their own data, so the part that was asked for may appear a moment later.
    scrollBehavior: async (to, from, saved) => {
        if (saved || !to.hash) return saved ?? { top: 0 };
        for (let i = 0; i < 40 && !document.getElementById(to.hash.slice(1)); i++) await new Promise((ok) => setTimeout(ok, 100));
        const el = document.getElementById(to.hash.slice(1)); if (!el) return { top: 0 };
        if (!['event', 'darasa', 'mfululizo', 'kifaa'].some((k) => to.query[k])) bring(el);   // these are brought by PublicProgrammes and PublicClasses
        return false;
    },
    routes: [
        { path: '/', name: 'landing', component: Landing },
        // Links that people share. They open the public page at the class or teaching; the server gives their name and picture (ShareController).
        { path: '/darasa/:id(\\d+)', redirect: (to) => ({ path: '/', query: { darasa: to.params.id }, hash: '#classes' }) },
        { path: '/maktaba', redirect: { path: '/', hash: '#library' } },
        { path: '/maktaba/:id(\\d+)', redirect: (to) => ({ path: '/', query: { mfululizo: to.params.id }, hash: '#library' }) },
        { path: '/maktaba/somo/:id(\\d+)', redirect: (to) => ({ path: '/', query: { kifaa: to.params.id }, hash: '#library' }) },
        { path: '/terms', name: 'terms', component: () => import('./pages/Legal.vue'), props: { name: 'terms' } },
        { path: '/privacy', name: 'privacy', component: () => import('./pages/Legal.vue'), props: { name: 'privacy' } },
        { path: '/somo/:id(\\d+)', name: 'lesson', component: () => import('./pages/Lesson.vue') },
        { path: '/safari', name: 'safari', component: () => import('./pages/Safari.vue') },
        { path: '/gallery/:id(\\d+)?', name: 'site-gallery', component: () => import('./pages/SiteGallery.vue') },
        { path: '/about', name: 'about', component: () => import('./pages/About.vue') },
        { path: '/partner', name: 'partner', component: () => import('./pages/Partner.vue') },
        { path: '/login', name: 'login', component: Login, meta: { guest: true } },
        { path: '/forgot', name: 'forgot', component: () => import('./pages/Forgot.vue'), meta: { guest: true } },
        { path: '/register', name: 'register', component: () => import('./pages/Register.vue'), meta: { guest: true } },
        {
            path: '/app', component: MemberLayout, meta: { auth: true },
            children: [
                page('', 'home', () => import('./pages/Dashboard.vue')),
                page('activities', 'activities', () => import('./pages/Activities.vue')),
                { ...page('plan-events', 'plan-events', () => import('./pages/Activities.vue'), 'activities'), props: { manage: true } },
                page('gallery/:id(\\d+)?', 'gallery', () => import('./components/gallery/EventsGallery.vue')),
                page('my-contributions', 'my-contributions', () => import('./pages/MyContributions.vue')),
                page('testimonies', 'testimonies', () => import('./pages/Testimonies.vue')),
                page('prayer', 'prayer', () => import('./pages/Prayer.vue')),
                page('absences', 'absences', () => import('./pages/Absences.vue')),
                page('absences/all', 'absence-list', () => import('./pages/AbsenceList.vue')),
                page('attendance', 'attendance', () => import('./pages/Attendance.vue'), 'attendance'),
                page('classes', 'classes', () => import('./pages/Classes.vue')),
                page('classes/:id(\\d+)/test', 'class-test', () => import('./pages/ClassTest.vue')),
                page('class-comparison', 'class-comparison', () => import('./pages/ClassComparison.vue')),
                page('classes/:id(\\d+)/pretest', 'class-pretest', () => import('./pages/ClassPreTest.vue')),
                page('classes/:id(\\d+)/questions', 'class-questions', () => import('./pages/ClassQuestions.vue')),
                page('discipleship', 'discipleship', () => import('./pages/Discipleship.vue')),
                page('mentors', 'mentors', () => import('./pages/Mentors.vue'), 'care'),
                page('home-groups', 'home-groups', () => import('./pages/HomeGroups.vue')),
                page('roster', 'roster', () => import('./pages/Roster.vue')),
                page('calling', 'calling', () => import('./pages/Calling.vue')),
                page('giftings', 'giftings', () => import('./pages/Giftings.vue'), 'giftings'),
                page('bible', 'bible', () => import('./pages/Bible.vue')),
                page('bible/read/:chapter(\\d+)?', 'bible-read', () => import('./pages/BibleRead.vue')),
                page('bible-report', 'bible-report', () => import('./pages/BibleReport.vue'), 'bible'),
                page('growth', 'growth', () => import('./pages/Growth.vue')),
                page('growth-analysis', 'growth-analysis', () => import('./pages/GrowthAnalysis.vue'), 'admin'),
                page('kdtc-report', 'kdtc-report', () => import('./pages/OrganisationReport.vue'), 'seeReport'),
                page('department-report', 'department-report', () => import('./pages/DepartmentReport.vue'), 'department'),
                page('sign-reports/:id(\\d+)?', 'sign-reports', () => import('./pages/SignReports.vue')),
                page('shared-reports/:id(\\d+)?', 'shared-reports', () => import('./pages/SharedReports.vue')),
                page('statement', 'statement', () => import('./pages/Statement.vue'), 'seeFinance'),
                page('safari', 'journey', () => import('./components/SafariCourse.vue')),
                page('safari/words', 'journey-words', () => import('./pages/SafariWords.vue'), 'admin'),
                page('library', 'library', () => import('./pages/Library.vue')),
                page('chat/:id(\\d+)?', 'chat', () => import('./pages/Chat.vue')),
                page('logins', 'logins', () => import('./pages/Logins.vue'), 'admin'),
                page('chat-admin', 'chat-admin', () => import('./pages/ChatAdmin.vue'), 'admin'),
                page('tasks', 'tasks', () => import('./pages/Tasks.vue')),
                page('care', 'care', () => import('./pages/Care.vue')),
                page('assets', 'assets', () => import('./pages/Assets.vue'), 'property'),
                page('budget', 'budget', () => import('./pages/Budget.vue'), 'staff'),
                page('projects', 'projects', () => import('./pages/Projects.vue'), 'staff'),
                page('notices', 'notices', () => import('./pages/Notices.vue')),
                page('profile', 'profile', () => import('./pages/Profile.vue')),
                page('overview', 'overview', () => import('./pages/Overview.vue'), 'admin'),
                page('members', 'members', () => import('./pages/Members.vue'), 'members'),
                page('certificates', 'certificates', () => import('./pages/Certificates.vue'), 'admin'),
                page('partners', 'partners', () => import('./pages/Partners.vue'), 'admin'),
                page('site', 'site', () => import('./pages/Site.vue'), 'admin'),
                page('emails', 'emails', () => import('./pages/Emails.vue'), 'admin'),
                page('sms', 'sms', () => import('./pages/Sms.vue'), 'admin'),
                page('leadership', 'leadership', () => import('./pages/Leadership.vue'), 'admin'),
                page('departments', 'departments', () => import('./pages/Departments.vue'), 'staff'),
                page('accounting', 'accounting', () => import('./pages/Accounting.vue'), 'accounting'),
                page('accounts', 'accounts', () => import('./pages/Accounts.vue'), 'seeFinance'),
                page('finance', 'finance', () => import('./pages/Finance.vue'), 'seeFinance'),
                page('expenses', 'expenses', () => import('./pages/Expenses.vue'), 'staff'),
                page('reports', 'reports', () => import('./pages/Reports.vue')),
                page('automation', 'automation', () => import('./pages/Automation.vue'), 'admin'),
                page('my-centre', 'my-centre', () => import('./pages/MyCentre.vue'), 'centre'),
                page('guide', 'guide', () => import('./pages/Guide.vue')),
                page('records', 'records', () => import('./pages/Records.vue'), 'admin'),
                page('setup', 'setup', () => import('./pages/Setup.vue'), 'admin'),
            ],
        },
        { path: '/:any(.*)*', redirect: '/' },
    ],
});

// The server checks every request itself; this only sends people to a screen they can use.
let build;
router.beforeEach((to, from) => {
    // A newer version was released while the app was open: load it on the way to the next page.
    build ??= store.state?.build;
    if (build && store.state?.build && store.state.build !== build && from.matched.length && to.path !== from.path) { window.location.assign(to.fullPath); return false; }
    const me = store.state?.me;
    if (to.matched.some((r) => r.meta.auth) && !me) { try { sessionStorage.setItem('kdtc-next', to.fullPath); } catch { /* private mode */ } return { name: 'login' }; }
    if (to.meta.guest && me) return { name: 'home' };
    if (to.meta.needs && !me?.can[to.meta.needs]) return { name: 'home' };
});

export default router;

import { computed, reactive, ref, watch } from 'vue';
import { locale, t } from './i18n';

/** Everything the server allows this person to see (see app/Services/StateBuilder.php). */
export const store = reactive({ state: null, busy: false, reading: 0, toast: '', question: null, crop: null });
export const me = computed(() => store.state?.me);
export const can = computed(() => me.value?.can ?? {});

let timer;
export function say(text) {
    if (!text) return;
    store.toast = text;
    clearTimeout(timer);
    timer = setTimeout(() => { store.toast = ''; }, 4000);
}

export class ApiError extends Error {
    constructor(message, status, errors) { super(message); this.status = status; this.errors = errors ?? {}; }
}

/** One call to the server, without a message on the screen or a new state. */
export async function request(method, url, body) {
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    let response;
    try {
        response = await fetch(`/api/${url}`, {
            method, credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Locale': locale.lang, 'X-XSRF-TOKEN': token, ...(body ? { 'Content-Type': 'application/json' } : {}) },
            body: body ? JSON.stringify(body) : undefined,
        });
    } catch {
        throw new ApiError(t('No connection. Check your internet and try again.', 'Hakuna mtandao. Kagua intaneti kisha jaribu tena.'), 0);
    }
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const text = (response.status >= 500 && response.status !== 502) || !data.message ? t('Something went wrong. Try again.', 'Kuna hitilafu. Jaribu tena.') : data.message;
        throw new ApiError(text, response.status, data.errors);
    }
    return data;
}

/** Sends a change, then shows the message and the fresh data. */
export async function api(method, url, body) {
    store.busy = true;
    try {
        let data;
        try {
            data = await request(method, url, body);
        } catch (e) {
            if (e.status !== 419) throw e;                 // the page was open for long: get a new token, then once more
            await load();
            data = await request(method, url, body);
        }
        if (data.state) store.state = data.state;
        say(data.message);
        return data;
    } catch (e) {
        if (e.status === 401) await load();
        throw e;
    } finally {
        store.busy = false;
    }
}

// Coming back to the app after a while brings fresh data, and shows whether a newer version is out.
let seen = Date.now();
document.addEventListener('visibilitychange', () => { if (document.hidden) seen = Date.now(); else if (store.state && Date.now() - seen > 60000) load().catch(() => {}); });

export const load = async () => { store.state = (await request('GET', 'state')).state; };
/** The server's clock in milliseconds. A phone with the wrong time still opens a meeting at the right moment. */
let skew = 0; watch(() => store.state?.now, (n) => { if (n) skew = n * 1000 - Date.now(); }, { flush: 'sync' });
export const serverNow = () => Date.now() + skew;

/** Reads one page's own data; call reload() after a change. */
export function usePage(url, first) {
    const page = reactive({ data: first, ready: false, problem: '' });
    let last = 0;
    page.reload = async () => {
        const turn = ++last; const from = typeof url === 'function' ? url() : url;
        if (!from) return;   // nothing chosen yet
        store.reading++;
        try {
            const data = await request('GET', from);
            if (turn === last) { page.data = data; page.problem = ''; page.ready = true; }
        } catch (e) { if (turn === last) page.problem = e.message; } finally { store.reading--; }
    };
    page.reload();
    return page;
}
export const project = (id) => store.state.projects?.find((p) => p.id === id);

/** For buttons without a form: problems appear as a message. */
export const act = (method, url, body) => api(method, url, body).catch((e) => { say(e.message); return null; });

/** Yes/no question; resolves to true or false. */
export const ask = (text) => new Promise((resolve) => { store.question = { text, resolve }; });

/** Form values, field errors and sending in one object. */
export function useForm(values) {
    const form = reactive({
        data: { ...values }, errors: {}, problem: '', sending: false,
        reset(next = values) { form.data = { ...next }; form.errors = {}; form.problem = ''; },
        async send(method, url) {
            form.sending = true; form.errors = {}; form.problem = '';
            try {
                return await api(method, url, form.data);
            } catch (e) {
                form.errors = Object.fromEntries(Object.entries(e.errors ?? {}).map(([k, v]) => [k, v[0]]));
                if (!Object.keys(form.errors).length) form.problem = e.message;
                return null;
            } finally { form.sending = false; }
        },
    });
    return form;
}

export const fund = (id) => store.state.funds?.find((f) => f.id === id);
export const department = (id) => (store.state.departments ?? store.state.public.departments).find((d) => d.id === id);

/** The clock of the page, moving every few seconds, for whatever begins and ends by time. */
export const clockNow = ref(serverNow()); setInterval(() => { clockNow.value = serverNow(); }, 3000);
/** soon, live or held, from the server's 'at' and 'until' (seconds). */
export const phase = (x) => (clockNow.value < x.at * 1000 ? 'soon' : clockNow.value < x.until * 1000 ? 'live' : 'held');

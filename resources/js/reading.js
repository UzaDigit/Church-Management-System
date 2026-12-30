/**
 * Shows a document inside KDTC. Each function draws into `box` and answers { pages, zoom(z), stop() }.
 * The heavy parts are loaded only when somebody opens that kind of document.
 */
import { t } from './i18n';

const MARKS = { 0xa7: '▪', 0xd8: '➢', 0xfc: '✓', 0xa8: '◻', 0xe0: '→', 0x2d: '–' };
const TYPES = { pdf, docx, pptx, xlsx, txt };
export const canRead = (r) => !!r.file && (r.file_name ?? '').split('.').pop().toLowerCase() in TYPES;

export async function read(item, box, signal) {
    const answer = await fetch(item.file, { credentials: 'same-origin', cache: item.whole ? 'no-store' : 'default', headers: { 'X-KDTC-Reader': '1' }, signal });
    if (!answer.ok || answer.redirected) throw new Error(t('This document could not be opened. Check your internet and try again.', 'Hati hii haikufunguka. Kagua intaneti kisha jaribu tena.'));
    const data = await answer.arrayBuffer();
    if (signal.aborted) throw new DOMException('', 'AbortError');
    return TYPES[item.file_name.split('.').pop().toLowerCase()](data, box, item.whole);
}

async function pdf(data, box) {
    const [lib, { default: Worker }] = await Promise.all([import('pdfjs-dist/legacy/build/pdf.min.mjs'), import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?worker')]);
    const worker = new lib.PDFWorker({ port: new Worker() });
    const job = lib.getDocument({ data, worker, isEvalSupported: false, useWasm: false, disableAutoFetch: true, wasmUrl: `${location.origin}/pdf/` });
    const doc = await job.promise;
    const first = (await doc.getPage(1)).getViewport({ scale: 1 });
    let scale = 1;
    const pages = Array.from({ length: doc.numPages }, (_, i) => {
        const el = document.createElement('div');
        el.className = 'sheet'; el.style.aspectRatio = `${first.width} / ${first.height}`; el.setAttribute('role', 'img');
        el.setAttribute('aria-label', t(`Page ${i + 1} of ${doc.numPages}`, `Ukurasa wa ${i + 1} kati ya ${doc.numPages}`));
        box.append(el);
        return { el, n: i + 1, near: false, drawn: 0, task: null };
    });
    // Only the pages near the reader are drawn, so that a long book does not fill the phone's memory.
    async function draw(p) {
        const width = Math.round(p.el.clientWidth * Math.min(devicePixelRatio || 1, 2));
        if (!p.near || !width || p.drawn === width) return;
        p.drawn = width; p.task?.cancel();
        try {
            const page = await doc.getPage(p.n);
            const size = page.getViewport({ scale: 1 });
            p.el.style.aspectRatio = `${size.width} / ${size.height}`;
            const viewport = page.getViewport({ scale: Math.min(width / size.width, Math.sqrt(9e6 / (size.width * size.height))) });
            const canvas = document.createElement('canvas');
            canvas.width = Math.floor(viewport.width); canvas.height = Math.floor(viewport.height);
            const task = p.task = page.render({ canvas, viewport });
            await task.promise;
            if (p.near && p.task === task) p.el.replaceChildren(canvas);
            // The words, for screen readers.
            if (!p.words) { p.words = true; const w = (await page.getTextContent()).items.map((x) => x.str).join(' ').trim(); if (w) p.el.setAttribute('aria-label', `${p.el.getAttribute('aria-label')}. ${w}`); }
        } catch (e) { if (e?.name !== 'RenderingCancelledException') p.drawn = 0; }
    }
    const see = new IntersectionObserver((list) => list.forEach((x) => {
        const p = pages.find((q) => q.el === x.target);
        p.near = x.isIntersecting;
        if (p.near) draw(p); else { p.task?.cancel(); p.task = null; p.drawn = 0; p.el.replaceChildren(); }
    }), { root: box.parentElement, rootMargin: '100% 0px' });
    pages.forEach((p) => see.observe(p.el));
    const again = () => pages.forEach(draw);
    addEventListener('resize', again);
    return {
        pages: pages.map((p) => p.el),
        zoom(z) { scale = z; box.style.width = `${scale * 100}%`; box.style.setProperty('--grow', scale); again(); },
        stop() { removeEventListener('resize', again); see.disconnect(); job.destroy(); worker.destroy(); },
    };
}

async function docx(data, box, whole = false) {
    const { renderAsync } = await import('docx-preview');
    // On a phone the words fill the screen, as in a book; on a computer the pages look as they were made.
    const narrow = !whole && box.clientWidth < 820;
    box.classList.add('word'); box.classList.toggle('flow', narrow);
    await renderAsync(data, box, null, { className: 'kdtc-docx', ignoreFonts: true, useBase64URL: true, renderAltChunks: false, ignoreWidth: narrow, ignoreHeight: narrow, breakPages: true });
    // Word draws its bullets with the Symbol and Wingdings fonts, which phones do not have.
    box.querySelectorAll('style').forEach((x) => { if (/[\uf000-\uf0ff]/.test(x.textContent)) x.textContent = x.textContent.replace(/[\uf000-\uf0ff]/g, (c) => MARKS[c.charCodeAt(0) & 255] ?? '•').replace(/font-family:\s*"?(Symbol|Wingdings)\b[^;}]*/g, 'font-family: inherit'); });
    links(box);
    // whole: the page as it will be printed, also on a phone, made to fit the width.
    const page = whole && box.querySelector('section.kdtc-docx'); const fit = page ? Math.min(1, box.parentElement.clientWidth / (page.offsetWidth + 16)) : 1; box.style.setProperty('--zoom', fit);
    return { pages: narrow ? [] : [...box.querySelectorAll('section.kdtc-docx')], zoom(z) { box.style.setProperty('--zoom', z * fit); }, stop() {} };
}

async function pptx(data, box) {
    const { PptxViewer, RECOMMENDED_ZIP_LIMITS } = await import('@aiden0z/pptx-renderer');
    box.classList.add('slides');
    const place = document.createElement('div'); box.append(place);
    const viewer = await PptxViewer.open(data, place, { zipLimits: RECOMMENDED_ZIP_LIMITS, pdfjs: false, lazySlides: true, lazyMedia: true, fitMode: 'contain', scrollContainer: box.parentElement, listOptions: { windowed: true, initialSlides: 4, batchSize: 4 } });
    links(box);
    return { get pages() { return [...place.querySelectorAll('[data-slide-index]')]; }, zoom(z) { viewer.setZoom(z * 100); }, stop() { viewer.destroy(); } };
}

async function xlsx(data, box) {
    const { default: readAll } = await import('read-excel-file/universal-single-thread');
    const sheets = (await readAll(data)).filter((s) => s.data.length);
    const say = (v) => (v == null ? '' : v instanceof Date ? v.toISOString().slice(0, 10) : typeof v === 'number' ? v.toLocaleString('en-US', { maximumFractionDigits: 4 }) : v === true ? t('Yes', 'Ndiyo') : v === false ? t('No', 'Hapana') : String(v));
    box.classList.add('tables');
    for (const s of sheets) {
        const name = document.createElement('h3'); name.textContent = s.sheet;
        const wrap = document.createElement('div'); wrap.className = 'wide'; const table = document.createElement('table');
        for (const row of s.data.slice(0, 3000)) { const tr = table.insertRow(); for (const v of row) { const td = tr.insertCell(); td.textContent = say(v); if (typeof v === 'number') td.className = 'num'; } }
        wrap.append(table); box.append(name, wrap);
        if (s.data.length > 3000) { const p = document.createElement('p'); p.textContent = t(`The first 3,000 of ${s.data.length} rows are shown.`, `Zimeonyeshwa safu 3,000 za kwanza kati ya ${s.data.length}.`); box.append(p); }
    }
    return { pages: [], zoom(z) { box.style.setProperty('--zoom', z); }, stop() {} };
}

async function txt(data, box) {
    const p = document.createElement('div'); p.className = 'plain'; p.textContent = new TextDecoder().decode(data);
    box.append(p);
    return { pages: [], zoom(z) { box.style.setProperty('--zoom', z); }, stop() {} };
}

/** Links inside a document open beside KDTC. Links to a place in the document itself stay. */
function links(box) {
    box.querySelectorAll('a[href]').forEach((a) => { if (/^https?:/i.test(a.getAttribute('href'))) { a.target = '_blank'; a.rel = 'noopener noreferrer'; } else if (!a.getAttribute('href').startsWith('#')) a.removeAttribute('href'); });
}

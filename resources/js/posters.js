/**
 * Pictures made from a title: a KDTC scene (public/art/scenes), the words on its left, a short golden line under them, and the logo.
 * 1280 x 720. The scene is guessed from the words; whoever makes it may choose another.
 */
export const SCENES = ['cup', 'butterfly', 'growth', 'called', 'cross', 'kingdom', 'prayer', 'meeting', 'report', 'shepherd', 'together', 'overcome', 'new', 'who', 'broken', 'city'];
const LIGHT = ['new', 'city'];
const WORDS = [[/ripoti|report|taarifa|ratiba|fomu|mwongozo/, 'report'], [/uanafunzi|mwanafunzi|discipl|kukua|ukuaji|grow/, 'growth'], [/badili|mabadiliko|chang|transform/, 'butterfly'], [/barak|bless|neema|grace|utoaji|sadaka/, 'cup'], [/\bomb|maombi|sala|pray|kufunga/, 'prayer'], [/msalaba|damu|deni|wokovu|cross|salvation/, 'cross'], [/wito|itwa|kusudi|call|purpose/, 'called'], [/ufalme|kingdom|biblia|neno|bible|word/, 'kingdom'], [/shind|vikwazo|jaribu|overcom|vita/, 'overcome'], [/ibada|kadosh|mkutano|semina|jumapili|service|meeting|gathering/, 'meeting'], [/mbingu|umilele|milele|etern|heaven/, 'city'], [/mwanzo|mpya|new|begin/, 'new'], [/kristo|yesu|mchungaji|christ|jesus|shepherd/, 'shepherd'], [/roho|pamoja|familia|ndoa|spirit|family|together/, 'together'], [/dhambi|kuvunj|kuharib|sin|broken/, 'broken'], [/utambulisho|mimi|identity/, 'who']];
export const guess = (title, kind = '') => WORDS.find(([w]) => w.test((title ?? '').toLowerCase()))?.[1] ?? (['document', 'book', 'link'].includes(kind) ? 'kingdom' : 'meeting');

const kept = new Map();
const image = (src) => { if (!kept.has(src)) kept.set(src, new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => { kept.delete(src); no(new Error(src)); }; i.src = src; })); return kept.get(src); };
function lay(ctx, text, width) {
    for (let size = 126; size >= 50; size -= 4) {
        ctx.font = `900 ${size}px "Alegreya Sans"`; const lines = []; let line = '';
        for (const w of text.split(/\s+/).filter(Boolean)) { const next = line ? `${line} ${w}` : w; if (ctx.measureText(next).width > width && line) { lines.push(line); line = w; } else line = next; }
        if (line) lines.push(line);
        if (lines.length * size * 0.95 <= 330 && lines.every((l) => ctx.measureText(l).width <= width) && lines.length <= (size > 96 ? 2 : size > 70 ? 3 : 5)) return { size, lines };
    }
    return { size: 50, lines: [text.slice(0, 60)] };
}
/** @returns a JPEG as data URL */
export async function drawPoster({ scene, title, sub = '' }) {
    const [back, logo] = await Promise.all([image(`/art/scenes/${scene}.jpg`), image('/logo.png'), document.fonts.load('900 100px "Alegreya Sans"'), document.fonts.load('700 44px "Alegreya Sans"')]);
    const c = Object.assign(document.createElement('canvas'), { width: 1280, height: 720 }); const x = c.getContext('2d'); const light = LIGHT.includes(scene);
    x.drawImage(back, 0, 0, 1280, 720); x.drawImage(logo, 60, 48, 78, 78);
    const { size, lines } = lay(x, title.trim() || 'KDTC', 560); let y = lines.length > 2 ? 160 + size * 0.75 : 250;
    x.font = `900 ${size}px "Alegreya Sans"`; x.fillStyle = light ? '#12333b' : '#F9F3E0'; for (const l of lines) { x.fillText(l, 64, y); y += size * 0.95; }
    if (sub.trim()) { x.font = '700 44px "Alegreya Sans"'; x.fillStyle = light ? '#7a4a10' : '#ffd37a'; x.fillText(sub.trim(), 66, y - size * 0.95 + 72, 580); }
    return c.toDataURL('image/jpeg', 0.86);
}

import { say } from './store';
import { crop } from './picture';
import { t } from './i18n';

/** The size asked for wherever a thumbnail is chosen. Every place that shows one uses the same 16:9 shape. */
export const thumbSize = () => t('Best thumbnail size: 1280 × 720 pixels (wide, 16:9), JPG or PNG. You can move and enlarge it after choosing.', 'Ukubwa sahihi wa picha: 1280 × 720 pixels (ya mlalo, 16:9), JPG au PNG. Ukishaichagua unaweza kuisogeza na kuikuza.');

/** The person places the thumbnail in a 16:9 frame. Null when they cancel or the picture does not open. */
export async function shrink(f, width = 640, height = 360) {
    try { return await crop(f, width, height); } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); return null; }
}

/** One small picture from an uploaded video. Some phones cannot do it; then the card simply has no picture. */
export const picture = (f) => new Promise((resolve) => {
    if (!f.type.startsWith('video/')) return resolve(null);
    const v = Object.assign(document.createElement('video'), { muted: true, playsInline: true, preload: 'auto', src: URL.createObjectURL(f) });
    const end = (x) => { clearTimeout(limit); URL.revokeObjectURL(v.src); resolve(x); };
    const limit = setTimeout(() => end(null), 8000);
    v.onloadeddata = () => { v.currentTime = Math.min(2, (v.duration || 2) / 3); };
    v.onseeked = () => { try { const w = 480; const c = Object.assign(document.createElement('canvas'), { width: w, height: Math.round((w * v.videoHeight) / v.videoWidth) }); c.getContext('2d').drawImage(v, 0, 0, c.width, c.height); end(c.toDataURL('image/jpeg', 0.7)); } catch { end(null); } };
    v.onerror = () => end(null);
});

/** A picture for the gallery: at most `most` pixels on its longer side. Drawing it again also removes where and with what it was taken. */
export async function copies(file, sizes = [[1800, .82], [560, .74]]) {
    const src = URL.createObjectURL(file);
    try {
        const img = new Image(); img.src = src; await img.decode();
        const out = [];
        for (const [most, quality] of sizes) {
            const k = Math.min(1, most / Math.max(img.naturalWidth, img.naturalHeight));
            const c = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(img.naturalWidth * k)), height: Math.max(1, Math.round(img.naturalHeight * k)) });
            const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.imageSmoothingQuality = 'high'; g.drawImage(img, 0, 0, c.width, c.height);
            out.push({ blob: await new Promise((ok) => c.toBlob(ok, 'image/jpeg', quality)), width: c.width, height: c.height });
        }
        return out;
    } finally { URL.revokeObjectURL(src); }
}

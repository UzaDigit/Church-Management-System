import { say } from './store';
import { t } from './i18n';

/** The size asked for wherever a thumbnail is chosen. Every place that shows one uses the same 16:9 shape. */
export const thumbSize = () => t('Best thumbnail size: 1280 × 720 pixels (wide, 16:9), JPG or PNG. Another shape is cut at the edges, so keep words and faces in the middle.', 'Ukubwa sahihi wa picha: 1280 × 720 pixels (ya mlalo, 16:9), JPG au PNG. Umbo lingine litakatwa pembeni, hivyo weka maneno na nyuso katikati.');

/** Makes a chosen picture small enough to keep with the item. */
export async function shrink(f) {
    const address = URL.createObjectURL(f);
    try {
        const image = new Image(); image.src = address; await image.decode();
        const k = Math.min(1, 640 / Math.max(image.naturalWidth, image.naturalHeight));
        const c = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(image.naturalWidth * k)), height: Math.max(1, Math.round(image.naturalHeight * k)) });
        const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(image, 0, 0, c.width, c.height);
        return c.toDataURL('image/jpeg', 0.8);
    } catch { say(t('This picture cannot be opened. Choose a JPG or PNG.', 'Picha hii haifunguki. Chagua JPG au PNG.')); return null; } finally { URL.revokeObjectURL(address); }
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

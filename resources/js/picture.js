import { markRaw } from 'vue';
import { store } from './store';

/** The person places the picture in a frame of this shape (CropBox.vue). Gives a small JPEG, or null when they cancel. */
export async function crop(file, width, height, round = false) {
    const address = URL.createObjectURL(file);
    try {
        const image = new Image(); image.src = address; await image.decode();
        return await new Promise((resolve) => { store.crop = markRaw({ image, width, height, round, resolve }); });
    } finally { store.crop = null; URL.revokeObjectURL(address); }
}

/** The whole picture on a white square, for logos: nothing is cut off. */
export async function fit(file, side) {
    const address = URL.createObjectURL(file);
    try {
        const image = new Image(); image.src = address; await image.decode();
        const from = { w: image.naturalWidth || side, h: image.naturalHeight || side };
        const scale = (side * 0.94) / Math.max(from.w, from.h); const w = from.w * scale; const h = from.h * scale;
        const canvas = Object.assign(document.createElement('canvas'), { width: side, height: side }); const c = canvas.getContext('2d');
        c.fillStyle = '#fff'; c.fillRect(0, 0, side, side);
        c.drawImage(image, (side - w) / 2, (side - h) / 2, w, h);
        return canvas.toDataURL('image/jpeg', 0.9);
    } finally { URL.revokeObjectURL(address); }
}

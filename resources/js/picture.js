/** Cuts the middle of a picture to the size given, so a 5 MB phone picture becomes small and loses its location data. */
export async function cut(file, width, height) {
    const address = URL.createObjectURL(file);
    try {
        const image = new Image(); image.src = address; await image.decode();
        const scale = Math.max(width / image.naturalWidth, height / image.naturalHeight);
        const w = width / scale; const h = height / scale;
        const canvas = Object.assign(document.createElement('canvas'), { width, height }); const c = canvas.getContext('2d');
        c.fillStyle = '#fff'; c.fillRect(0, 0, width, height);
        c.drawImage(image, (image.naturalWidth - w) / 2, (image.naturalHeight - h) / 3, w, h, 0, 0, width, height);
        return canvas.toDataURL('image/jpeg', 0.85);
    } finally { URL.revokeObjectURL(address); }
}

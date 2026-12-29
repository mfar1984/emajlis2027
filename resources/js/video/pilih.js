/**
 * Pilihan gambar automatik. Kegemaran tuan rumah masuk dahulu. Selebihnya dipilih daripada seluruh majlis:
 * yang tajam dan cukup cahaya, daripada tetamu yang berlainan, dan bukan gambar yang hampir sama.
 */
const EDGE = 160;

/** @returns {{ r: number, score: number, print: Uint8Array }} */
export function judge(image) {
    const iw = image.naturalWidth, ih = image.naturalHeight, k = EDGE / Math.max(iw, ih);
    const w = Math.max(8, Math.round(iw * k)), h = Math.max(8, Math.round(ih * k));
    const pen = Object.assign(document.createElement('canvas'), { width: w, height: h }).getContext('2d', { willReadFrequently: true });
    const grey = (cw, ch) => {
        pen.drawImage(image, 0, 0, cw, ch);
        const { data } = pen.getImageData(0, 0, cw, ch);
        return Float32Array.from({ length: cw * ch }, (_, i) => data[i * 4] * .3 + data[i * 4 + 1] * .59 + data[i * 4 + 2] * .11);
    };
    const light = grey(w, h);
    let sum = 0, edges = 0, burnt = 0, n = 0;
    for (const each of light) { sum += each; if (each < 12 || each > 248) burnt++; }
    for (let y = 1; y < h - 1; y++) {
        for (let x = 1; x < w - 1; x++, n++) {
            const at = y * w + x;
            edges += Math.abs(4 * light[at] - light[at - 1] - light[at + 1] - light[at - w] - light[at + w]);
        }
    }
    const mean = sum / light.length, sharp = Math.min(1, edges / n / 24);
    const exposed = 1 - Math.min(1, Math.max(0, Math.abs(mean - 122) - 45) / 70);
    // Cap jari 8×8: sama ada setiap petak lebih cerah daripada jirannya.
    const tiny = grey(9, 8), print = new Uint8Array(64);
    for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) print[y * 8 + x] = tiny[y * 9 + x] > tiny[y * 9 + x + 1] ? 1 : 0;
    return { r: iw / ih, score: sharp * .6 + exposed * .4 - Math.min(.5, burnt / light.length), print };
}

const alike = (a, b) => a.print.reduce((sum, bit, at) => sum + (bit !== b.print[at]), 0) <= 9;

/**
 * @param {{ id: number, star: boolean, by: number, r: number, score: number, print: Uint8Array }[]} pool  mengikut turutan majlis
 */
export function choose(pool, count) {
    const picked = [], used = {};
    const take = (photo) => { picked.push(photo); used[photo.by] = (used[photo.by] ?? 0) + 1; };
    const worth = (photo) => photo.score - .12 * (used[photo.by] ?? 0);
    const best = (list, strict) => list.filter((photo) => ! picked.includes(photo) && ! (strict && picked.some((other) => alike(photo, other)))).sort((a, b) => worth(b) - worth(a))[0];
    const split = (list, parts) => Array.from({ length: parts }, (_, at) => list.slice(Math.floor(at * list.length / parts), Math.floor((at + 1) * list.length / parts)));

    const stars = pool.filter((photo) => photo.star), rest = pool.filter((photo) => ! photo.star);
    (stars.length > count ? split(stars, count).map((part) => part.toSorted?.((a, b) => b.score - a.score)[0] ?? part[0]) : stars).forEach(take);
    const need = Math.min(count - picked.length, rest.length);
    if (need > 0) split(rest, need).forEach((part) => { const photo = best(part, true); if (photo) take(photo); });
    // Bahagian majlis yang hanya ada gambar berulang diganti dengan yang terbaik dari bahagian lain. Gambar yang hampir sama tidak pernah ditambah.
    while (picked.length < count) {
        const photo = best(rest, true);
        if (! photo) break;
        take(photo);
    }
    return picked.map((photo) => photo.id).sort((a, b) => a - b);
}

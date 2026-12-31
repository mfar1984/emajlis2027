import { turned } from './arah';

/**
 * Photo booth: empat gambar berturut-turut menjadi satu gambar 2 × 2. Bentuk itu muat dalam album dan bingkai skrin dewan.
 * Semasa dikongsi, empat gambar yang sama disusun semula menjadi satu jalur. Lihat strip() dalam kongsi.js.
 */
export const SHOTS = 4, SECONDS = 3;
const CELL = [900, 1200], GAP = 30;
export const SHEET = [CELL[0] * 2 + GAP * 3, CELL[1] * 2 + GAP * 3];

/** Tempat setiap gambar dalam helaian: kiri, atas, lebar, tinggi. */
export const CELLS = [0, 1, 2, 3].map((n) => [GAP + (n % 2) * (CELL[0] + GAP), GAP + (n >> 1) * (CELL[1] + GAP), ...CELL]);

/**
 * Bahagian bingkai video yang benar-benar kelihatan, kerana video memenuhi skrin (object-fit: cover) dan tepinya terpotong.
 * Memulangkan kiri, atas, lebar dan tinggi dalam piksel video. `zoom` ialah zoom digital, dan `ratio` memotongnya lagi di tengah, untuk photo booth.
 */
export function seen(video, zoom = 1, ratio = 0) {
    const { videoWidth: w, videoHeight: h, clientWidth: across, clientHeight: down } = video;
    const scale = across && down ? Math.max(across / w, down / h) * zoom : 0;
    let [wide, high] = scale ? [Math.min(w, across / scale), Math.min(h, down / scale)] : [w / zoom, h / zoom];
    if (ratio) [wide, high] = [Math.min(wide, high * ratio), Math.min(high, wide / ratio)];
    [wide, high] = [Math.round(wide), Math.round(high)];
    return [Math.round((w - wide) / 2), Math.round((h - high) / 2), wide, high];
}

/** Bingkai video sekarang, dipotong seperti `seen()`. Kamera depan dicerminkan, sama seperti pada skrin. */
export function freeze(video, mirrored, [x, y, w, h], [width, height] = [w, h]) {
    const canvas = Object.assign(document.createElement('canvas'), { width, height }), pen = canvas.getContext('2d');
    if (mirrored) {
        pen.translate(width, 0);
        pen.scale(-1, 1);
    }
    pen.imageSmoothingQuality = 'high';
    pen.drawImage(video, x, y, w, h, 0, 0, width, height);
    return canvas;
}

/** Satu gambar photo booth: bahagian dalam bingkai 3:4 (.km-bingkai) di tengah skrin. Bingkai itu melintang jika telefon dipegang melintang (lihat arah.js). */
export const grab = (video, mirrored, zoom, turn = 0) => {
    const cell = turn % 2 ? [CELL[1], CELL[0]] : CELL;
    return turned(freeze(video, mirrored, seen(video, zoom, cell[0] / cell[1]), cell), turn);
};

export function sheet() {
    const canvas = Object.assign(document.createElement('canvas'), { width: SHEET[0], height: SHEET[1] }), pen = canvas.getContext('2d');
    pen.fillStyle = '#fffaf3';
    pen.fillRect(0, 0, ...SHEET);
    return { canvas, put: (image, n) => pen.drawImage(image, ...CELLS[n]) };
}

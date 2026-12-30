/**
 * Photo booth: empat gambar berturut-turut menjadi satu gambar 2 × 2. Bentuk itu muat dalam album dan bingkai skrin dewan.
 * Semasa dikongsi, empat gambar yang sama disusun semula menjadi satu jalur. Lihat strip() dalam kongsi.js.
 */
export const SHOTS = 4, SECONDS = 3;
const CELL = [900, 1200], GAP = 30;
export const SHEET = [CELL[0] * 2 + GAP * 3, CELL[1] * 2 + GAP * 3];

/** Tempat setiap gambar dalam helaian: kiri, atas, lebar, tinggi. */
export const CELLS = [0, 1, 2, 3].map((n) => [GAP + (n % 2) * (CELL[0] + GAP), GAP + (n >> 1) * (CELL[1] + GAP), ...CELL]);

/** Bahagian tengah bingkai video, sama seperti yang kelihatan pada pemidang tilik 3:4. */
export function grab(video, mirrored) {
    const canvas = Object.assign(document.createElement('canvas'), { width: CELL[0], height: CELL[1] }), pen = canvas.getContext('2d');
    const scale = Math.max(CELL[0] / video.videoWidth, CELL[1] / video.videoHeight), [w, h] = [video.videoWidth * scale, video.videoHeight * scale];
    if (mirrored) {
        pen.translate(CELL[0], 0);
        pen.scale(-1, 1);
    }
    pen.imageSmoothingQuality = 'high';
    pen.drawImage(video, (CELL[0] - w) / 2, (CELL[1] - h) / 2, w, h);
    return canvas;
}

export function sheet() {
    const canvas = Object.assign(document.createElement('canvas'), { width: SHEET[0], height: SHEET[1] }), pen = canvas.getContext('2d');
    pen.fillStyle = '#fffaf3';
    pen.fillRect(0, 0, ...SHEET);
    return { canvas, put: (image, n) => pen.drawImage(image, ...CELLS[n]) };
}

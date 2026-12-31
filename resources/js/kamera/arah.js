/**
 * Arah telefon dipegang. Apabila kunci putaran telefon hidup, halaman dan video kekal tegak walaupun telefon dipegang melintang,
 * jadi gambarnya terbaring. Penderia telefon memberitahu arah sebenar, dan gambar dipusingkan sebelum ia dicap dan disimpan.
 */
const rad = Math.PI / 180;
let up = null, asked = false;

const feel = ({ beta, gamma }) => {
    if (beta === null || gamma === null) return;
    // Arah "atas" pada muka telefon: x ke tepi kanan, y ke tepi atas.
    up = [-Math.cos(beta * rad) * Math.sin(gamma * rad), Math.sin(beta * rad)];
};
const watch = () => {
    // Didaftar semula selepas dibenarkan, kerana pendengar yang lebih awal mungkin tidak dihidupkan.
    removeEventListener('deviceorientation', feel);
    addEventListener('deviceorientation', feel);
};

/** iPhone dan Chrome baharu hanya memberikan penderia selepas tetamu membenarkannya, dan hanya boleh ditanya semasa ketikan. Ditanya sekali sahaja, dan tidak ditanya jika penderia sudah berjalan. */
export async function sense(tapped = false) {
    const Sensor = window.DeviceOrientationEvent;
    if (! Sensor) return;
    if (! tapped) return watch();
    if (up || asked || ! Sensor.requestPermission) return;
    asked = true;
    if (await Sensor.requestPermission().catch(() => '') === 'granted') watch();
}

/** Bilangan pusingan 90° ikut arah jam yang menegakkan gambar. Sifar jika telefon mendatar di atas meja, serong atau tidak diketahui. */
export function quarters(video) {
    if (! up || Math.hypot(...up) < .5) return 0;
    // Video yang sudah diputarkan oleh telefon tidak dipusing sekali lagi.
    if ((video.videoWidth > video.videoHeight) !== (innerWidth > innerHeight)) return 0;
    const screen = window.orientation ?? window.screen.orientation?.angle ?? 0;
    const off = ((screen - Math.atan2(up[0], up[1]) / rad) % 360 + 360) % 360;
    const turn = Math.round(off / 90);
    return Math.abs(off - turn * 90) <= 35 ? turn % 4 : 0;
}

export function turned(canvas, turn) {
    if (! turn) return canvas;
    const { width, height } = canvas, side = turn % 2;
    const next = Object.assign(document.createElement('canvas'), side ? { width: height, height: width } : { width, height }), pen = next.getContext('2d');
    pen.translate(next.width / 2, next.height / 2);
    pen.rotate(turn * Math.PI / 2);
    pen.drawImage(canvas, -width / 2, -height / 2);
    return next;
}

/**
 * Cap tepi gambar, seperti kamera filem lama: nama acara, tarikh dan masa gambar diambil.
 *
 * Ia dilukis di telefon, jadi nama dalam apa-apa tulisan (termasuk 中文) memakai fon telefon itu sendiri. Pelayan menampalnya
 * selepas tona filem, supaya warnanya kekal. Lihat Album::stamp().
 *
 * Gambar tegak: di tepi kanan, dibaca dari bawah ke atas. Gambar melintang: di tepi bawah.
 * Panjangnya paling banyak SAFE daripada sisi pendek dan sentiasa di tengah, jadi ia tidak terpotong apabila album atau skrin dewan
 * memangkas gambar menjadi segi empat.
 */
const SAFE = .74;
const FONT = '"JetBrains Mono Variable", ui-monospace, Menlo, "PingFang SC", "Noto Sans SC", "Microsoft YaHei", monospace';
const face = (size) => `700 ${size}px ${FONT}`;

export const loadStampFont = () => document.fonts?.load(face(20), 'A9').catch(() => {});

/** "29.12.2026  9:07 PM" dalam zon masa majlis, walau apa pun zon telefon tetamu. */
export function stampTime(at, zone) {
    const part = Object.fromEntries(new Intl.DateTimeFormat('en-US', { timeZone: zone, day: '2-digit', month: '2-digit', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true }).formatToParts(at).map(({ type, value }) => [type, value]));
    return `${part.day}.${part.month}.${part.year}  ${part.hour}:${part.minute} ${part.dayPeriod}`;
}

/** Kanvas lut sinar yang ditampal di tengah tepi kanan (tegak) atau tengah tepi bawah (melintang) gambar `width` × `height`. */
export function drawStamp(width, height, name, time) {
    const short = Math.min(width, height), most = short * SAFE, upright = height >= width;
    const pen = document.createElement('canvas').getContext('2d');
    // Jarak antara huruf dilukis sendiri, kerana letterSpacing tiada dalam Safari lama. Tulisan bersambung tidak boleh dipisahkan.
    const letters = (text) => (/^[\u0020-\u024f\u2010-\u2027\u3000-\u9fff\uff00-\uffef]*$/.test(text) ? [...text] : [text]);
    const measure = (text, size) => {
        pen.font = face(size);
        return letters(text).reduce((sum, each) => sum + pen.measureText(each).width + size * .1, 0);
    };
    const full = (title) => (title ? `${title}  /  ${time}` : time);
    let title = name.trim().replace(/\s+/g, ' ').toLocaleUpperCase(), size = short * .036;
    const least = short * .025;
    // Nama panjang dikecilkan dahulu. Jika masih tidak muat, hujung nama dipotong, bukan tarikhnya.
    size = Math.max(least, Math.min(size, size * most / measure(full(title), size)));
    if (measure(full(title), size) > most + 1) {
        const all = [...title];
        while (all.length > 1 && measure(full(`${all.join('').trimEnd()}…`), size) > most) all.pop();
        title = `${all.join('').trimEnd()}…`;
    }
    const text = full(title), long = Math.ceil(measure(text, size) + size * 2), deep = Math.ceil(size * 2.9);
    const canvas = Object.assign(document.createElement('canvas'), upright ? { width: deep, height: long } : { width: long, height: deep });
    const ink = canvas.getContext('2d');
    if (upright) {
        ink.translate(0, long);
        ink.rotate(-Math.PI / 2);
    }
    ink.font = face(size);
    ink.textBaseline = 'middle';
    const write = (how) => {
        let x = size;
        for (const each of letters(text)) {
            ink[how](each, x, deep / 2);
            x += ink.measureText(each).width + size * .1;
        }
    };
    // Cahaya jingga seperti lampu kamera filem, kemudian garis gelap yang nipis supaya ia boleh dibaca di atas baju putih.
    ink.shadowColor = 'rgb(255 84 20 / .7)';
    ink.shadowBlur = size * .5;
    ink.fillStyle = '#ff6a1f';
    write('fillText');
    ink.shadowColor = 'rgb(50 12 0 / .6)';
    ink.shadowBlur = size * .14;
    ink.lineJoin = 'round';
    ink.lineWidth = size * .13;
    ink.strokeStyle = 'rgb(70 18 0 / .62)';
    write('strokeText');
    ink.shadowColor = 'transparent';
    ink.fillStyle = '#ff7a2e';
    write('fillText');
    return canvas;
}

/** Tempat cap pada gambar, dalam peratus, untuk ditunjukkan di atas gambar yang belum dicap. */
export const stampPlace = (canvas, width, height) => (height >= width
    ? `right:0;top:${50 - canvas.height / height * 50}%;width:${canvas.width / width * 100}%`
    : `bottom:0;left:${50 - canvas.width / width * 50}%;width:${canvas.width / width * 100}%`);

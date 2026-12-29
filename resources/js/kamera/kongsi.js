/**
 * Kongsi atau simpan satu gambar dengan frame acara dan logo penaja. Semuanya dilukis dalam telefon, jadi ia berfungsi tanpa talian
 * dan sebelum gambar itu sampai ke album.
 *
 * Dibuka dengan $dispatch('kongsi', { url, tone, cap }). Tona dan cap hanya diberi untuk gambar yang belum dicuci oleh pelayan.
 */
const WIDE = 1080, PAD = 44;
const THEMES = { false: { paper: '#fffaf3', ink: '#33211b', soft: '#8a6a58', line: '#d9a441' }, true: { paper: '#1d1310', ink: '#fff6ef', soft: '#d9b9a6', line: '#ff7a2e' } };
const SERIF = '"Playfair Display", "Noto Serif SC", "Songti SC", Georgia, serif';
const SANS = '"Plus Jakarta Sans Variable", "PingFang SC", "Noto Sans SC", "Microsoft YaHei", sans-serif';

const sheet = (width, height) => Object.assign(document.createElement('canvas'), { width: Math.round(width), height: Math.round(height) });

async function picture(url) {
    const image = Object.assign(new Image(), { src: url });
    await image.decode();
    return image;
}

/** Tona yang sama seperti Album::tint(), kerana gambar dalam telefon masih belum bertona. */
export function tint(canvas, tone) {
    const [contrast, red, green, blue] = { warm: [-6, 16, 4, -14], classic: [8, 10, 16, -2], mono: [-14, 0, 0, 0] }[tone] ?? [];
    if (contrast === undefined) return;
    const pen = canvas.getContext('2d'), frame = pen.getImageData(0, 0, canvas.width, canvas.height), { data } = frame;
    const force = ((100 - contrast) / 100) ** 2, curve = (add) => Uint8ClampedArray.from({ length: 256 }, (_, value) => (value - 127.5) * force + 127.5 + add);
    const [r, g, b] = [curve(red), curve(green), curve(blue)];
    for (let at = 0; at < data.length; at += 4) {
        // Bintik halus: titik terang atau gelap yang hampir lut sinar.
        const grain = Math.random() * .055, light = Math.random() < .5 ? 0 : 255 * grain, keep = 1 - grain;
        const grey = tone === 'mono' ? data[at] * .299 + data[at + 1] * .587 + data[at + 2] * .114 : null;
        data[at] = r[Math.round(grey ?? data[at])] * keep + light;
        data[at + 1] = g[Math.round(grey ?? data[at + 1])] * keep + light;
        data[at + 2] = b[Math.round(grey ?? data[at + 2])] * keep + light;
    }
    pen.putImageData(frame, 0, 0);
}

/** Gambar siap: tona, kemudian cap di tempat yang sama seperti Album::stamp(). */
async function develop({ url, tone, cap }, width) {
    const [photo, mark] = await Promise.all([picture(url), cap ? picture(cap) : null]);
    const scale = Math.min(width ? width / photo.naturalWidth : 1, 2560 / Math.max(photo.naturalWidth, photo.naturalHeight));
    const canvas = sheet(photo.naturalWidth * scale, photo.naturalHeight * scale), pen = canvas.getContext('2d');
    pen.imageSmoothingQuality = 'high';
    pen.drawImage(photo, 0, 0, canvas.width, canvas.height);
    tint(canvas, tone);
    if (mark) {
        const w = mark.naturalWidth * scale, h = mark.naturalHeight * scale;
        const [x, y] = canvas.height >= canvas.width ? [canvas.width - w, (canvas.height - h) / 2] : [(canvas.width - w) / 2, canvas.height - h];
        pen.drawImage(mark, x, y, w, h);
    }
    return canvas;
}

/** Logo tanpa ruang kosong di tepinya, dan sama ada ia terlalu serupa dengan warna frame untuk dilihat. */
function trim(image, dark) {
    const scale = Math.min(1, 480 / Math.max(image.naturalWidth || 480, image.naturalHeight || 480));
    const canvas = sheet(Math.max(1, image.naturalWidth * scale), Math.max(1, image.naturalHeight * scale)), pen = canvas.getContext('2d');
    pen.drawImage(image, 0, 0, canvas.width, canvas.height);
    const { data } = pen.getImageData(0, 0, canvas.width, canvas.height);
    let [left, top, right, bottom, seen, near] = [canvas.width, canvas.height, -1, -1, 0, 0];
    for (let at = 3; at < data.length; at += 4) {
        if (data[at] < 24) continue;
        const spot = (at - 3) / 4, x = spot % canvas.width, y = Math.floor(spot / canvas.width);
        left = Math.min(left, x); right = Math.max(right, x); top = Math.min(top, y); bottom = Math.max(bottom, y);
        const light = data[at - 3] * .299 + data[at - 2] * .587 + data[at - 1] * .114;
        seen++;
        if (dark ? light < 90 : light > 205) near++;
    }
    if (right < 0) return null;
    const cut = sheet(right - left + 1, bottom - top + 1);
    cut.getContext('2d').drawImage(canvas, -left, -top);
    // Logo yang memenuhi segi empatnya sudah mempunyai latar sendiri.
    const solid = seen > cut.width * cut.height * .97;
    return { canvas: cut, plate: ! solid && near > seen * .4 };
}

/** Satu atau dua baris logo di tengah, semuanya kelihatan sama besar. */
function rows(logos, room) {
    const lines = logos.length > 5 ? [logos.slice(0, Math.ceil(logos.length / 2)), logos.slice(Math.ceil(logos.length / 2))] : logos.length ? [logos] : [];
    const tall = lines.length > 1 ? 66 : 84, gap = 36;
    return lines.map((line) => {
        const items = line.map((logo) => {
            const ratio = logo.canvas.width / logo.canvas.height, h = Math.min(tall, tall * 2.6 / ratio), pad = logo.plate ? 12 : 0;
            return { ...logo, w: h * ratio, h, pad };
        });
        const full = items.reduce((sum, { w, pad }) => sum + w + pad * 2, 0) + gap * (items.length - 1);
        return { items, scale: Math.min(1, room / full), full, tall: tall + 24, gap };
    });
}

/** Saiz huruf yang muat dalam satu baris, dan teks yang dipotong jika ia masih terlalu panjang. */
function fit(pen, text, most, size, least, font) {
    pen.font = font(size);
    size = Math.max(least, Math.min(size, size * most / pen.measureText(text).width));
    pen.font = font(size);
    const all = [...text];
    while (all.length > 1 && pen.measureText(all.length < [...text].length ? `${all.join('')}…` : text).width > most + 1) all.pop();
    return { size, text: all.length < [...text].length ? `${all.join('').trimEnd()}…` : text };
}

export async function compose(shot, frame, logos) {
    const photo = await develop(shot, WIDE - PAD * 2), ink = THEMES[Boolean(frame.dark)];
    await Promise.all([document.fonts?.load(`500 60px ${SERIF}`, frame.name), document.fonts?.load(`600 28px ${SANS}`, frame.line)]).catch(() => {});
    const ready = logos.map((logo) => trim(logo, frame.dark)).filter(Boolean), lines = rows(ready, WIDE - PAD * 2);
    const foot = 190 + lines.reduce((sum, line) => sum + line.tall, lines.length ? 44 : 0) + 74;
    const canvas = sheet(WIDE, PAD + photo.height + foot), pen = canvas.getContext('2d'), middle = WIDE / 2;
    pen.fillStyle = ink.paper;
    pen.fillRect(0, 0, canvas.width, canvas.height);
    pen.drawImage(photo, (WIDE - photo.width) / 2, PAD);
    pen.textAlign = 'center';
    pen.textBaseline = 'alphabetic';
    let y = PAD + photo.height;

    const serif = (size) => `500 ${size}px ${SERIF}`, sans = (size) => `600 ${size}px ${SANS}`;
    const name = fit(pen, frame.name, WIDE - PAD * 2, 72, 40, serif);
    pen.fillStyle = ink.ink;
    pen.fillText(name.text, middle, y + 102);
    const line = fit(pen, frame.line, WIDE - PAD * 2, 30, 20, sans);
    pen.fillStyle = ink.soft;
    pen.fillText(line.text, middle, y + 158);
    y += 190;

    if (lines.length) {
        pen.fillStyle = ink.line;
        pen.fillRect(middle - 40, y + 4, 80, 3);
        y += 34;
        pen.imageSmoothingQuality = 'high';
        for (const row of lines) {
            let x = middle - row.full * row.scale / 2;
            for (const { canvas: logo, w, h, pad, plate } of row.items) {
                const [wide, high] = [w * row.scale, h * row.scale], edge = pad * row.scale, top = y + (row.tall - high) / 2;
                if (plate) {
                    pen.fillStyle = frame.dark ? '#fff' : '#33211b';
                    pen.beginPath();
                    // Safari lama tiada roundRect.
                    pen.roundRect ? pen.roundRect(x, top - edge, wide + edge * 2, high + edge * 2, 12) : pen.rect(x, top - edge, wide + edge * 2, high + edge * 2);
                    pen.fill();
                }
                pen.drawImage(logo, x + edge, top, wide, high);
                x += wide + edge * 2 + row.gap * row.scale;
            }
            y += row.tall;
        }
        y += 10;
    }

    pen.font = sans(24);
    pen.fillStyle = ink.soft;
    pen.fillText(frame.site, middle, y + 34);
    return canvas;
}

const file = (canvas, name) => new Promise((done, fail) => canvas.toBlob((blob) => (blob ? done(new File([blob], `${name}.jpg`, { type: 'image/jpeg' })) : fail(new Error('canvas'))), 'image/jpeg', .92));

export default (frame) => {
    let logos = null, shot = null, made = {}, job = 0;
    const load = () => logos ??= Promise.all(frame.logos.map((url) => picture(url).catch(() => null))).then((all) => {
        // Logo yang gagal dimuat dicuba semula pada kali berikutnya.
        if (all.includes(null)) logos = null;
        return all.filter(Boolean);
    });
    const able = (each) => { try { return Boolean(navigator.canShare?.({ files: [each] })); } catch { return false; } };

    return {
        framed: true, url: '', ready: false, failed: false, sharing: able(new File(['x'], 'x.jpg', { type: 'image/jpeg' })), note: '',
        init() {
            // Logo dimuat awal, supaya frame lengkap walaupun talian dewan terputus kemudian.
            setTimeout(load, 2500);
            this.$refs.kongsi.addEventListener('close', () => this.clear());
        },
        clear() {
            job++;
            Object.values(made).forEach(({ url }) => URL.revokeObjectURL(url));
            made = {};
            this.url = '';
            this.ready = false;
        },
        open(next) {
            this.clear();
            shot = next;
            this.note = '';
            this.$refs.kongsi.showModal();
            this.make();
        },
        wrap(framed) {
            this.framed = framed;
            this.make();
        },
        /** Fail disediakan sebelum butang ditekan, kerana iPhone hanya membuka menu kongsi terus selepas tekanan. */
        async make() {
            const mine = ++job, { framed } = this;
            this.ready = this.failed = false;
            try {
                if (! made[framed]) {
                    const canvas = framed ? await compose(shot, frame, await load()) : await develop(shot);
                    const done = await file(canvas, frame.file);
                    if (mine !== job) return;
                    made[framed] = { file: done, url: URL.createObjectURL(done) };
                }
                this.url = made[framed].url;
                this.ready = true;
            } catch {
                if (mine === job) this.failed = true;
            }
        },
        async share() {
            this.note = '';
            try {
                await navigator.share({ files: [made[this.framed].file] });
            } catch (error) {
                // Tetamu menutup menu kongsi: bukan ralat.
                if (error.name !== 'AbortError') this.note = frame.text.error;
            }
        },
        save() {
            Object.assign(document.createElement('a'), { href: this.url, download: made[this.framed].file.name }).click();
            this.note = frame.text.saved;
        },
    };
};

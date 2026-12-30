/**
 * Kongsi atau simpan satu gambar dengan frame acara dan logo penaja. Semuanya dilukis dalam telefon, jadi ia berfungsi tanpa talian
 * dan sebelum gambar itu sampai ke album.
 *
 * Dibuka dengan $dispatch('kongsi', { url, tone, cap, booth }). Tona dan cap hanya diberi untuk gambar yang belum dicuci oleh pelayan.
 */
import { CELLS, SHEET, SHOTS } from './booth';

const WIDE = 1080;
const SERIF = '"Playfair Display", "Noto Serif SC", "Songti SC", Georgia, serif';
const SANS = '"Plus Jakarta Sans Variable", "PingFang SC", "Noto Sans SC", "Microsoft YaHei", sans-serif';
const MONO = '"JetBrains Mono Variable", ui-monospace, Menlo, "PingFang SC", "Noto Sans SC", monospace';

/**
 * Reka bentuk frame, seperti ShareFrame::STYLES. `edge` ialah tepi kiri dan kanan, `top` ruang di atas gambar, `end` ruang di bawah.
 * `name` ialah saiz terbesar nama acara dan hurufnya.
 */
const STYLES = {
    polaroid: { paper: '#ffffff', ink: '#2d211c', soft: '#8b7a70', dark: false, edge: 52, top: 52, end: 14, name: [104, (size) => `400 ${size}px "Great Vibes", ${SERIF}`], line: SANS },
    penuh: { paper: '#1a0f0a', ink: '#ffffff', soft: '#ffd9c2', dark: true, edge: 0, top: 0, end: 8, name: [88, (size) => `500 ${size}px ${SERIF}`], line: SANS },
    emas: { paper: '#fbf5e9', ink: '#6d2c3a', soft: '#8a6424', dark: false, edge: 92, top: 92, end: 70, name: [94, (size) => `400 ${size}px Marcellus, ${SERIF}`], line: SANS },
    filem: { paper: '#14100e', ink: '#ff7a2e', soft: '#f3e3d6', dark: true, edge: 95, top: 48, end: 20, name: [62, (size) => `700 ${size}px ${MONO}`], line: MONO, upper: true },
};
const looks = (frame) => STYLES[frame.style] ?? STYLES.polaroid;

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

/** Nama acara, tarikh, logo dan alamat laman, bermula pada y = 0. Tanpa `draw`, ia hanya memulangkan tingginya. */
function footer(pen, frame, logos, width, draw) {
    const style = looks(frame), middle = width / 2, room = width - Math.max(style.edge * 1.15, 60) * 2, lines = rows(logos, room), sans = (size) => `600 ${size}px ${style.line}`;
    if (! draw) return 180 + lines.reduce((sum, line) => sum + line.tall, lines.length ? 16 : 0) + 62 + style.end;
    pen.textAlign = 'center';
    pen.textBaseline = 'alphabetic';
    const title = style.upper ? frame.name.toLocaleUpperCase() : frame.name;
    // Huruf tangan sukar dibaca jika nama ditaip dengan huruf besar semuanya.
    const face = frame.style === 'polaroid' && title === title.toLocaleUpperCase() ? (size) => `500 ${size * .8}px ${SERIF}` : style.name[1];
    const name = fit(pen, title, room, style.name[0], 30, face);
    pen.fillStyle = style.ink;
    pen.fillText(name.text, middle, 104);
    const line = fit(pen, frame.line, room, 30, 20, sans);
    pen.fillStyle = style.soft;
    pen.fillText(line.text, middle, 160);
    let y = 180;

    if (lines.length) {
        y += 8;
        pen.imageSmoothingQuality = 'high';
        for (const row of lines) {
            let x = middle - row.full * row.scale / 2;
            for (const { canvas: logo, w, h, pad, plate } of row.items) {
                const [wide, high] = [w * row.scale, h * row.scale], edge = pad * row.scale, top = y + (row.tall - high) / 2;
                if (plate) {
                    pen.fillStyle = style.dark ? '#fff' : '#33211b';
                    box(pen, x, top - edge, wide + edge * 2, high + edge * 2, 12);
                    pen.fill();
                }
                pen.drawImage(logo, x + edge, top, wide, high);
                x += wide + edge * 2 + row.gap * row.scale;
            }
            y += row.tall;
        }
        y += 8;
    }

    pen.font = sans(24);
    pen.fillStyle = style.soft;
    pen.fillText(frame.site, middle, y + 40);
}

/** Segi empat berbucu bulat. Safari lama tiada roundRect. */
function box(pen, x, y, w, h, r) {
    pen.beginPath();
    pen.moveTo(x + r, y);
    pen.arcTo(x + w, y, x + w, y + h, r);
    pen.arcTo(x + w, y + h, x, y + h, r);
    pen.arcTo(x, y + h, x, y, r);
    pen.arcTo(x, y, x + w, y, r);
    pen.closePath();
}

/** Garis emas dengan daun di setiap bucu, atau lubang roll filem di kiri dan kanan. */
function adorn(pen, frame, w, h) {
    if (frame.style === 'filem') {
        const count = Math.round(h / 88), step = h / count;
        pen.fillStyle = '#f3e3d6';
        for (let n = 0; n < count; n++) for (const x of [22, w - 62]) {
            box(pen, x, (n + .5) * step - 22, 40, 44, 7);
            pen.fill();
        }
    }
    if (frame.style !== 'emas') return;
    pen.strokeStyle = pen.fillStyle = '#b98a35';
    pen.lineWidth = 2.5;
    for (const [inset, radius] of [[32, 34], [46, 24]]) {
        box(pen, inset, inset, w - inset * 2, h - inset * 2, radius);
        pen.stroke();
    }
    const leaf = new Path2D('M0 0c20-8 42 2 48 22-20 5-40-2-48-22zM0 0c-8 20 2 42 22 48 5-20-2-40-22-48z');
    for (const [x, y, right, down] of [[60, 60, 1, 1], [w - 60, 60, -1, 1], [w - 60, h - 60, -1, -1], [60, h - 60, 1, -1]]) {
        pen.save();
        pen.translate(x, y);
        pen.scale(right, down);
        pen.globalAlpha = .28;
        pen.fill(leaf);
        pen.globalAlpha = 1;
        pen.stroke(leaf);
        pen.beginPath();
        pen.arc(0, 0, 6, 0, 7);
        pen.fill();
        pen.restore();
    }
}

/** Kertas dengan ruang gambar setinggi `tall`, dan kaki frame pada skala `scale` bermula pada `tall`. */
async function mount(frame, logos, width, tall, scale = 1) {
    const style = looks(frame);
    await Promise.all([style.name[1](60), `600 28px ${style.line}`, `500 60px ${SERIF}`].map((face) => document.fonts?.load(face, frame.name + frame.line))).catch(() => {});
    const ready = logos.map((logo) => trim(logo, style.dark)).filter(Boolean), base = width / scale;
    const canvas = sheet(width, tall + footer(null, frame, ready, base) * scale), pen = canvas.getContext('2d');
    pen.fillStyle = style.paper;
    pen.fillRect(0, 0, canvas.width, canvas.height);
    adorn(pen, frame, canvas.width, canvas.height);
    pen.imageSmoothingQuality = 'high';
    return { canvas, pen, foot(from = tall) {
        pen.save();
        pen.translate(0, from);
        pen.scale(scale, scale);
        footer(pen, frame, ready, base, true);
        pen.restore();
    } };
}

export async function compose(shot, frame, logos) {
    const style = looks(frame), photo = await develop(shot, WIDE - style.edge * 2), { width: w, height: h } = photo, upright = h > w * 1.1;

    if (frame.style === 'penuh') {
        const made = await mount(frame, logos, WIDE, h), { canvas, pen } = made, foot = canvas.height - h;
        // Gambar tegak: tulisan di atas gambar. Gambar melintang: di bawahnya, supaya muka dan cap tarikh tidak tertutup.
        const out = upright ? sheet(w, h) : canvas, ink = upright ? out.getContext('2d') : pen, from = upright ? h - foot - 170 : h - 90;
        ink.drawImage(photo, 0, 0);
        const shade = ink.createLinearGradient(0, from, 0, upright ? h - foot + 60 : h);
        shade.addColorStop(0, 'rgb(26 15 10 / 0)');
        shade.addColorStop(1, upright ? 'rgb(26 15 10 / .86)' : 'rgb(26 15 10)');
        ink.fillStyle = shade;
        ink.fillRect(0, from, w, h - from);
        if (! upright) {
            made.foot();
            return canvas;
        }
        const words = await mount(frame, logos, WIDE, 0);
        words.pen.clearRect(0, 0, WIDE, foot);
        words.foot(0);
        ink.drawImage(words.canvas, 0, h - foot);
        return out;
    }

    const made = await mount(frame, logos, WIDE, style.top + h), { canvas, pen } = made, [x, y] = [style.edge, style.top];
    pen.save();
    if (frame.style === 'emas' && upright) {
        // Lengkung yang rendah, supaya cap tarikh di tepi kanan tidak terpotong.
        const rise = Math.min(h * .25, w * .36);
        pen.beginPath();
        pen.moveTo(x, y + h);
        pen.lineTo(x, y + rise);
        pen.ellipse(x + w / 2, y + rise, w / 2, rise, 0, Math.PI, 0);
        pen.lineTo(x + w, y + h);
        pen.closePath();
        pen.clip();
    } else if (frame.style !== 'polaroid') {
        box(pen, x, y, w, h, 16);
        pen.clip();
    }
    pen.drawImage(photo, x, y);
    pen.restore();
    made.foot();
    return canvas;
}

/** Jalur photo booth: empat gambar 2 × 2 tadi, satu di bawah yang lain. Nama dan tarikh ada di bawahnya, jadi cap tidak dipakai. */
export async function strip(shot, frame, logos) {
    const photo = await develop({ ...shot, cap: '' }), scale = photo.width / SHEET[0];
    const [edge, top] = { emas: [76, 118], filem: [82, 40], penuh: [28, 28] }[frame.style] ?? [40, 40], [width, gap] = [720, 18], side = width - edge * 2;
    const { canvas, pen, foot } = await mount(frame, logos, width, top + (side + gap) * SHOTS - gap, .78);
    CELLS.forEach(([x, y, w, h], n) => {
        // Segi empat sama, sedikit ke atas kerana muka jarang berada di bawah.
        pen.drawImage(photo, x * scale, (y + (h - w) * .3) * scale, w * scale, w * scale, edge, top + n * (side + gap), side, side);
    });
    foot();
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
        look: 'framed', booth: false, url: '', ready: false, failed: false, sharing: able(new File(['x'], 'x.jpg', { type: 'image/jpeg' })), note: '',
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
            this.booth = Boolean(next.booth);
            this.look = this.booth ? 'strip' : this.look === 'strip' ? 'framed' : this.look;
            this.note = '';
            this.$refs.kongsi.showModal();
            this.make();
        },
        wrap(look) {
            this.look = look;
            this.make();
        },
        /** Fail disediakan sebelum butang ditekan, kerana iPhone hanya membuka menu kongsi terus selepas tekanan. */
        async make() {
            const mine = ++job, { look } = this;
            this.ready = this.failed = false;
            try {
                if (! made[look]) {
                    const canvas = look === 'bare' ? await develop(shot) : await (look === 'strip' ? strip : compose)(shot, frame, await load());
                    const done = await file(canvas, frame.file);
                    if (mine !== job) return;
                    made[look] = { file: done, url: URL.createObjectURL(done) };
                }
                this.url = made[look].url;
                this.ready = true;
            } catch {
                if (mine === job) this.failed = true;
            }
        },
        async share() {
            this.note = '';
            try {
                await navigator.share({ files: [made[this.look].file] });
            } catch (error) {
                // Tetamu menutup menu kongsi: bukan ralat.
                if (error.name !== 'AbortError') this.note = frame.text.error;
            }
        },
        save() {
            Object.assign(document.createElement('a'), { href: this.url, download: made[this.look].file.name }).click();
            this.note = frame.text.saved;
        },
    };
};

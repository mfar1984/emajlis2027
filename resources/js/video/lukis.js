/**
 * Lukisan video ringkasan. plan() menyusun babak, dan draw() melukis satu saat daripadanya pada kanvas.
 * Pratonton dan fail MP4 memakai lukisan yang sama, jadi apa yang dilihat ialah apa yang disimpan.
 */
export const SIZES = { tall: [1080, 1920], wide: [1920, 1080] };

const TITLE = 3.8, STEP = 2.7, PAIR = 3.4, WALL = 4.2, END = 4.4, FADE = .55;
/** Bahagian gambar yang boleh dipangkas sebelum ia ditunjukkan penuh dengan latar kabur. 3:4 pada skrin 9:16 ialah 25%. */
const CROP = .27;

const clamp = (x) => Math.min(1, Math.max(0, x));
const out = (x) => 1 - (1 - clamp(x)) ** 3;
const both = (x) => { const c = clamp(x); return c * c * (3 - 2 * c); };
const rgba = (hex, alpha) => `rgb(${[1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16)).join(' ')} / ${alpha})`;
/** Warna pintu kad boleh cerah, dan tulisan di atasnya sentiasa putih. */
const deeper = (hex) => `#${[1, 3, 5].map((at) => Math.round(parseInt(hex.slice(at, at + 2), 16) * .68).toString(16).padStart(2, '0')).join('')}`;
const lost = (ratio, frame) => 1 - Math.min(ratio / frame, frame / ratio);

/**
 * @param {{ id: number|string, r: number }[]} photos  mengikut turutan majlis; r ialah lebar dibahagi tinggi
 * @param {'tall'|'wide'} shape
 * @param {{ period: number, phase: number }|null} beat  rentak lagu, supaya gambar bertukar mengikutnya
 */
export function plan(photos, shape, beat = null) {
    const [w, h] = SIZES[shape], frame = w / h;
    const odd = (photo) => photo && lost(photo.r, frame) > CROP && (photo.r > 1) !== (frame > 1);
    const scenes = [];
    let at = 0, since = 0;
    while (at < photos.length) {
        const left = photos.length - at;
        if (since >= 4 && left >= 4) {
            scenes.push({ kind: 'wall', photos: photos.slice(at, at += 3), long: WALL });
            since = 0;
        } else if (odd(photos[at]) && odd(photos[at + 1])) {
            scenes.push({ kind: 'pair', photos: photos.slice(at, at += 2), long: PAIR });
            since++;
        } else {
            const photo = photos[at++];
            scenes.push({ kind: lost(photo.r, frame) <= CROP ? 'full' : 'float', photos: [photo], long: STEP });
            since++;
        }
    }
    const hero = photos.find((photo) => photo.star) ?? photos[photos.length >> 1];
    const all = [{ kind: 'title', photos: [hero], long: TITLE }, ...scenes, { kind: 'end', photos: [photos.at(-1)], long: END }];
    let time = 0;
    all.forEach((scene, index) => {
        let next = time + scene.long;
        // Pertukaran jatuh tepat pada rentak yang paling hampir.
        if (beat && index < all.length - 1) next = Math.max(time + 1.6, beat.phase + Math.round((next - beat.phase) / beat.period) * beat.period);
        Object.assign(scene, { index, from: time, to: next });
        time = next;
    });
    return { scenes: all, length: time, shape };
}

/**
 * @param {ReturnType<typeof plan>} film
 * @param {{ image: (id) => CanvasImageSource|undefined, look: { colours: Record<string, string>, font: [string, string, number, number] }, text: Record<string, string>, sample: boolean }} view
 */
export function painter(film, view) {
    const [W, H] = SIZES[film.shape], tall = H > W, U = Math.min(W, H) / 1080;
    const colours = { ...view.look.colours, door: deeper(view.look.colours.door) };
    const [family, , scale, weight] = view.look.font;
    const heading = (size) => `${weight} ${size}px "${family}", "Noto Serif SC", "Songti SC", serif`;
    const body = (size, bold = 500) => `${bold} ${size}px "Plus Jakarta Sans Variable", "PingFang SC", "Microsoft YaHei", "Noto Sans SC", system-ui, sans-serif`;
    const canvas = (w, h) => Object.assign(document.createElement('canvas'), { width: Math.ceil(w), height: Math.ceil(h) });
    const layer = canvas(W, H), over = layer.getContext('2d');
    const made = new Map(); // Latar kabur dan kad gambar, dibuat sekali bagi setiap gambar
    const size = (image) => [image.naturalWidth || image.width, image.naturalHeight || image.height];
    const keep = (key, make) => { if (! made.has(key)) made.set(key, make()); return made.get(key); };

    /** Penuhi satu ruang. y memilih bahagian yang dikekalkan: muka biasanya di atas tengah gambar. */
    function cover(ctx, image, x, y, w, h, zoom = 1, px = .5, py = .42) {
        const [iw, ih] = size(image), k = Math.max(w / iw, h / ih) * zoom, sw = w / k, sh = h / k;
        ctx.drawImage(image, (iw - sw) * px, (ih - sh) * py, sw, sh, x, y, w, h);
    }

    /** Kabur dengan mengecilkan gambar, kerana ctx.filter tiada dalam Safari lama. */
    const blurred = (id, image) => keep(`k${id}`, () => {
        let small = canvas(W / 12, H / 12);
        cover(small.getContext('2d'), image, 0, 0, small.width, small.height, 1.15);
        for (const by of [2, 2, 2]) {
            const less = canvas(small.width / by, small.height / by);
            const pen = less.getContext('2d');
            pen.imageSmoothingQuality = 'high';
            pen.drawImage(small, 0, 0, less.width, less.height);
            small = less;
        }
        for (const by of [2, 2, 2, 2]) {
            const more = canvas(small.width * by, small.height * by);
            const pen = more.getContext('2d');
            pen.imageSmoothingQuality = 'high';
            pen.drawImage(small, 0, 0, more.width, more.height);
            small = more;
        }
        return small;
    });

    /** Gambar dalam bingkai putih dengan bayang, dilukis sekali supaya setiap saat video cepat dibina. */
    const card = (key, image, w, h, edge, foot = edge) => keep(key, () => {
        const pad = 60 * U, made = canvas(w + pad * 2, h + pad * 2), pen = made.getContext('2d');
        pen.imageSmoothingQuality = 'high';
        pen.shadowColor = 'rgb(20 10 6 / .38)';
        pen.shadowBlur = 42 * U;
        pen.shadowOffsetY = 16 * U;
        pen.fillStyle = '#fffdfa';
        pen.fillRect(pad, pad, w, h);
        pen.shadowColor = 'transparent';
        cover(pen, image, pad + edge, pad + edge, w - edge * 2, h - edge - foot);
        return made;
    });

    function put(ctx, picture, x, y, zoom = 1, turn = 0, alpha = 1) {
        ctx.save();
        ctx.globalAlpha *= alpha;
        ctx.translate(x, y);
        ctx.rotate(turn * Math.PI / 180);
        ctx.scale(zoom, zoom);
        ctx.drawImage(picture, -picture.width / 2, -picture.height / 2);
        ctx.restore();
    }

    function shade(ctx, stops) {
        const paint = ctx.createLinearGradient(0, 0, 0, H);
        stops.forEach(([at, colour]) => paint.addColorStop(at, colour));
        ctx.fillStyle = paint;
        ctx.fillRect(0, 0, W, H);
    }

    function paper(ctx) {
        ctx.fillStyle = colours.paper;
        ctx.fillRect(0, 0, W, H);
        const glow = ctx.createRadialGradient(W / 2, H * .4, 0, W / 2, H * .4, Math.max(W, H) * .75);
        glow.addColorStop(0, 'rgb(255 255 255 / .35)');
        glow.addColorStop(1, rgba(colours.foil, .22));
        ctx.fillStyle = glow;
        ctx.fillRect(0, 0, W, H);
    }

    /** Pecahkan kepada baris yang seimbang. Tulisan tanpa ruang, seperti 中文, dipecahkan pada huruf. */
    function lines(ctx, text, width, most) {
        const parts = text.includes(' ') ? text.split(/(?<=\s)/) : [...text];
        for (let n = 1; n <= most; n++) {
            const rows = [];
            // Baris paling sempit yang masih memuatkan semuanya dalam n baris memberi baris yang hampir sama panjang.
            for (let limit = width / 3; limit <= width; limit += width / 40) {
                rows.length = 0;
                let row = '';
                for (const part of parts) {
                    if (row && ctx.measureText((row + part).trimEnd()).width > limit) { rows.push(row.trim()); row = ''; }
                    row += part;
                }
                rows.push(row.trim());
                if (rows.length <= n && rows.every((each) => ctx.measureText(each).width <= limit)) return rows;
            }
        }
        return null;
    }

    const fitted = (ctx, text, base, width, most) => keep(`t${text}${base}`, () => {
        for (let size = base; size > 24 * U; size *= .93) {
            ctx.font = heading(size);
            const rows = lines(ctx, text, width, most);
            if (rows) return { size, rows };
        }
        return { size: 24 * U, rows: [text] };
    });

    /** Tulisan naik dan muncul perlahan-lahan. Garis pertama bermula pada saat `start`. */
    function rise(ctx, t, start, draw) {
        const seen = out((t - start) / .9);
        if (! seen) return;
        ctx.save();
        ctx.globalAlpha *= seen;
        ctx.translate(0, (1 - seen) * 26 * U);
        draw();
        ctx.restore();
    }

    function centred(ctx, text, y, font, colour, spacing = 0) {
        ctx.font = font;
        ctx.fillStyle = colour;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'alphabetic';
        // Jarak antara huruf diabaikan oleh pelayar lama, dan tulisannya masih betul.
        if ('letterSpacing' in ctx) ctx.letterSpacing = `${spacing}px`;
        const wide = ctx.measureText(text).width, most = W * .88;
        ctx.save();
        ctx.translate(W / 2 + spacing / 2, y);
        if (wide > most) ctx.scale(most / wide, most / wide);
        ctx.fillText(text, 0, 0);
        ctx.restore();
        if ('letterSpacing' in ctx) ctx.letterSpacing = '0px';
    }

    const rowsOf = (ctx, text, times = 1) => fitted(ctx, text, 52 * U * scale * times, W * .86, 3);

    /** Tajuk dengan baris terakhirnya pada garis dasar `bottom`. */
    function title(ctx, text, bottom, colour, times = 1) {
        const { size: big, rows } = rowsOf(ctx, text, times);
        rows.forEach((row, at) => centred(ctx, row, bottom - (rows.length - 1 - at) * big * 1.12, heading(big), colour));
    }

    const tallness = (ctx, text) => { const { size: big, rows } = rowsOf(ctx, text); return big * (1.12 * (rows.length - 1) + .9); };

    const scene = {
        title(ctx, t, { photos: [photo], to, from }) {
            const image = view.image(photo.id), long = to - from;
            if (image) cover(ctx, image, 0, 0, W, H, 1.12 - .08 * both(t / long));
            const dark = colours.door;
            shade(ctx, [[0, rgba(dark, .3)], [.4, rgba(dark, .12)], [.72, rgba(dark, .72)], [1, rgba(dark, .92)]]);
            const { kicker, title: name, date, venue } = view.text;
            const foot = H - (tall ? 250 : 120) * U;
            const facts = [date, venue].filter(Boolean);
            rise(ctx, t, .9, () => facts.forEach((fact, at) => centred(ctx, fact, foot - (facts.length - 1 - at) * 50 * U, body(34 * U), 'rgb(255 255 255 / .9)')));
            const line = foot - facts.length * 50 * U - 26 * U, long2 = 130 * U * out((t - .6) / 1);
            ctx.fillStyle = colours.foil;
            ctx.fillRect(W / 2 - long2, line, long2 * 2, 2.5 * U);
            if (! name) return;
            const top = tallness(ctx, name);
            rise(ctx, t, .25, () => title(ctx, name, line - 62 * U, '#fff'));
            rise(ctx, t, .1, () => centred(ctx, kicker.toLocaleUpperCase(), line - 62 * U - top - 34 * U, body(27 * U, 600), 'rgb(255 255 255 / .85)', 6 * U));
        },

        full(ctx, t, { photos: [photo], index, from, to }) {
            const image = view.image(photo.id), go = both(t / (to - from + FADE)) , zoom = index % 2 ? 1.02 + .09 * go : 1.11 - .09 * go;
            if (image) cover(ctx, image, 0, 0, W, H, zoom, .5, .36 + .1 * (index % 3 ? go : 1 - go));
            shade(ctx, [[0, 'rgb(0 0 0 / .1)'], [.25, 'rgb(0 0 0 / 0)'], [.75, 'rgb(0 0 0 / 0)'], [1, 'rgb(0 0 0 / .16)']]);
        },

        float(ctx, t, { photos: [photo], from, to }) {
            const image = view.image(photo.id);
            if (! image) return;
            const go = t / (to - from + FADE);
            cover(ctx, blurred(photo.id, image), 0, 0, W, H, 1.05 + .06 * go);
            ctx.fillStyle = rgba(colours.door, .34);
            ctx.fillRect(0, 0, W, H);
            const [iw, ih] = size(image), edge = 14 * U, k = Math.min((W * .9 - edge * 2) / iw, (H * .84 - edge * 2) / ih);
            put(ctx, card(`f${photo.id}`, image, iw * k + edge * 2, ih * k + edge * 2, edge), W / 2, H / 2, .965 + .035 * out(t / 1.4) + .015 * go);
        },

        pair(ctx, t, { photos, index }) {
            paper(ctx);
            const gap = 34 * U, edge = 14 * U;
            photos.forEach((photo, at) => {
                const image = view.image(photo.id);
                if (! image) return;
                const [iw, ih] = size(image), room = tall ? [W * .9, (H * .86 - gap) / 2] : [(W * .88 - gap) / 2, H * .88];
                const k = Math.min((room[0] - edge * 2) / iw, (room[1] - edge * 2) / ih), w = iw * k + edge * 2, h = ih * k + edge * 2;
                const seen = out((t - .05 - at * .35) / 1), side = at ? 1 : -1, slide = (1 - seen) * 170 * U * side;
                const place = tall ? [W / 2 + slide, H / 2 + side * (h + gap) / 2] : [W / 2 + side * (w + gap) / 2, H / 2 + slide];
                put(ctx, card(`p${photo.id}`, image, w, h, edge), ...place, 1 + .012 * t, (at + index) % 2 ? .7 : -.7, seen);
            });
        },

        wall(ctx, t, { photos, index }) {
            paper(ctx);
            const flip = index % 2 ? -1 : 1;
            const spots = tall ? [[-.17, -.27, -6], [.19, .0, 5], [-.15, .275, -3]] : [[-.3, .03, -5], [0, -.03, 3], [.3, .04, 6]];
            const w = (tall ? 600 : 560) * U, h = (tall ? 690 : 690) * U;
            photos.forEach((photo, at) => {
                const image = view.image(photo.id), [x, y, turn] = spots[at], x0 = t - .05 - at * .42;
                if (! image || x0 <= 0) return;
                const seen = out(x0 / .75);
                put(ctx, card(`w${photo.id}`, image, w, h, 22 * U, 92 * U), W * (.5 + x * flip), H * (.5 + y) + (1 - seen) * -90 * U, 1.22 - .22 * seen + .008 * t, turn * flip + (1 - seen) * 7 * flip, clamp(x0 / .25));
            });
        },

        end(ctx, t, { photos: [photo], from, to }) {
            const image = view.image(photo.id);
            if (image) cover(ctx, blurred(photo.id, image), 0, 0, W, H, 1.1 + .015 * t);
            ctx.fillStyle = rgba(colours.door, .74);
            ctx.fillRect(0, 0, W, H);
            const { ending, title: name, date, brand } = view.text, middle = H * .5;
            if (ending) rise(ctx, t, .35, () => title(ctx, ending, middle, '#fff', .92));
            const long = 130 * U * out((t - .7) / 1);
            ctx.fillStyle = colours.foil;
            ctx.fillRect(W / 2 - long, middle + 62 * U, long * 2, 2.5 * U);
            rise(ctx, t, .9, () => [name, date].filter(Boolean).forEach((row, at) => centred(ctx, row, middle + (128 + at * 52) * U, body((at ? 30 : 36) * U, at ? 500 : 600), at ? 'rgb(255 255 255 / .8)' : '#fff')));
            rise(ctx, t, 1.3, () => centred(ctx, brand, H - (tall ? 150 : 70) * U, body(27 * U, 600), 'rgb(255 255 255 / .72)', 1 * U));
            const gone = clamp((t - (to - from) + .5) / .5);
            if (gone) { ctx.fillStyle = rgba(colours.door, gone); ctx.fillRect(0, 0, W, H); }
        },
    };

    const show = (ctx, each, time) => {
        ctx.fillStyle = colours.door;
        ctx.fillRect(0, 0, W, H);
        // Babak bermula ketika ia mula kelihatan, separuh FADE sebelum pertukaran.
        scene[each.kind](ctx, each.index ? Math.max(0, time - each.from + FADE / 2) : time, each);
    };

    return {
        /** Id gambar yang diperlukan sehingga beberapa saat ke hadapan. */
        needs: (time, ahead = 0) => new Set(film.scenes.filter((each) => each.to + FADE > time && each.from - FADE < time + ahead).flatMap((each) => each.photos.map((photo) => photo.id))),
        /** Buang salinan gambar yang babaknya sudah berlalu. */
        forget(id) { for (const key of ['k', 'f', 'p', 'w']) made.delete(key + id); },
        draw(ctx, time) {
            ctx.imageSmoothingQuality = 'high';
            const at = Math.max(0, film.scenes.findIndex((each) => time < each.to)), now = film.scenes[time >= film.length ? film.scenes.length - 1 : at];
            const next = film.scenes[now.index + 1], before = film.scenes[now.index - 1];
            const blend = (a, b, mix) => {
                show(ctx, a, time);
                if (mix <= 0) return;
                over.imageSmoothingQuality = 'high';
                show(over, b, time);
                // Helaian kertas menolak babak lama ke atas atau ke tepi. Gambar penuh bertukar perlahan-lahan.
                if (['pair', 'wall'].includes(b.kind)) {
                    const go = 1 - both(mix);
                    ctx.drawImage(layer, tall ? 0 : W * go, tall ? H * go : 0);
                } else {
                    ctx.save();
                    ctx.globalAlpha = both(mix);
                    ctx.drawImage(layer, 0, 0);
                    ctx.restore();
                }
            };
            if (next && time > now.to - FADE / 2) blend(now, next, (time - now.to) / FADE + .5);
            else if (before && time < now.from + FADE / 2) blend(before, now, (time - now.from) / FADE + .5);
            else show(ctx, now, time);
            if (view.sample) {
                ctx.save();
                ctx.translate(W / 2, H / 2);
                ctx.rotate(-Math.PI / 7);
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.font = body(120 * U, 700);
                ctx.fillStyle = 'rgb(255 255 255 / .3)';
                for (const y of [-H * .3, 0, H * .3]) ctx.fillText(view.text.watermark, 0, y);
                ctx.restore();
            }
        },
    };
}

/** Muatkan huruf tajuk dan huruf badan sebelum kanvas memakainya. */
export const fonts = ({ font: [family, , , weight] }, text) => Promise.all([`${weight} 60px "${family}"`, '500 30px "Plus Jakarta Sans Variable"', '600 30px "Plus Jakarta Sans Variable"'].map((font) => document.fonts.load(font, text).catch(() => {})));

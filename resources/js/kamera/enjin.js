/**
 * Enjin "Cantik" kamera tetamu: sentuhan wajah dan latar kabur. Semuanya berjalan dalam telefon, dan bentuk muka tidak diubah.
 * Jejari dikira daripada saiz wajah, jadi pratonton kecil dan gambar penuh kelihatan sama.
 * Fail ini dan modelnya (resources/mesin/) hanya dimuat apabila tetamu memakai kesan. Lihat kesan.js.
 */
import { FaceLandmarker, ImageSegmenter } from '@mediapipe/tasks-vision';
import machine from '../../mesin/mesin.bin?url';
import loader from '../../mesin/pemuat.js?url';
import facesModel from '../../mesin/wajah.bin?url';
import peopleModel from '../../mesin/orang.bin?url';

const OVAL = [10, 338, 297, 332, 284, 251, 389, 356, 454, 323, 361, 288, 397, 365, 379, 378, 400, 377, 152, 148, 176, 149, 150, 136, 172, 58, 132, 93, 234, 127, 162, 21, 54, 103, 67, 109];
const EYES = [[263, 249, 390, 373, 374, 380, 381, 382, 362, 398, 384, 385, 386, 387, 388, 466], [33, 7, 163, 144, 145, 153, 154, 155, 133, 173, 157, 158, 159, 160, 161, 246]];
const BROWS = [[70, 63, 105, 66, 107, 55, 65, 52, 53, 46], [300, 293, 334, 296, 336, 285, 295, 282, 283, 276]];
const LIPS = [61, 146, 91, 181, 84, 17, 314, 405, 321, 375, 291, 409, 270, 269, 267, 0, 37, 39, 40, 185];
const MOUTH = [78, 95, 88, 178, 87, 14, 317, 402, 318, 324, 308, 415, 310, 311, 312, 13, 82, 81, 80, 191];
const CHEEKS = [[50, 205], [280, 425]];
/** Jejari pelicin terbesar yang boleh disimpan dalam saluran hijau topeng, sebagai pecahan lebar gambar. */
const RADIUS = .12;

const VERTEX = `#version 300 es
in vec2 p; out vec2 uv; void main() { uv = p * .5 + .5; gl_Position = vec4(p, 0., 1.); }`;
const HEAD = `#version 300 es
precision highp float;
in vec2 uv; out vec4 o;
uniform sampler2D src, person, face, paint, soft, back;
uniform vec2 px, dir; uniform float aspect, size;
`;
const PASSES = {
    // Topeng orang hanya 256 piksel. Tepinya dirapatkan kepada tepi warna sebenar dalam gambar.
    edge: `void main() {
        vec3 c = texture(src, uv).rgb; float sum = 0., all = 0.;
        for (int y = -4; y <= 4; y++) for (int x = -4; x <= 4; x++) {
            vec2 at = uv + vec2(x, y) * px; vec3 d = texture(src, at).rgb - c;
            float w = exp(-dot(vec2(x, y), vec2(x, y)) / 12. - dot(d, d) * 90.);
            sum += texture(person, at).r * w; all += w;
        }
        o = vec4(smoothstep(.25, .72, sum / all));
    }`,
    // Kabur bulat seperti lensa. Orang tidak ikut dikira, jadi tiada bayang cahaya di keliling badan.
    lens: `void main() {
        vec3 sum = vec3(0.); float all = 0.;
        for (int i = 0; i < 72; i++) {
            float r = sqrt((float(i) + .5) / 72.), a = float(i) * 2.39996;
            vec2 at = uv + vec2(cos(a), sin(a) * aspect) * r * size;
            vec3 c = texture(src, at).rgb; float l = dot(c, vec3(.299, .587, .114));
            float w = (1. - texture(person, at).r + .0015) * (1. + 5. * l * l * l * l);
            sum += c * w; all += w;
        }
        o = vec4(sum / all, 1.);
    }`,
    settle: `void main() {
        vec3 sum = texture(src, uv).rgb;
        for (int i = 0; i < 16; i++) {
            float r = sqrt((float(i) + .5) / 16.), a = float(i) * 2.39996;
            sum += texture(src, uv + vec2(cos(a), sin(a) * aspect) * r * size).rgb;
        }
        o = vec4(sum / 17., 1.);
    }`,
    // Licinkan perbezaan kecil pada kulit, tetapi kekalkan tepi yang jelas seperti hidung, janggut dan cermin mata.
    skin: `uniform float smoothing; void main() {
        vec4 mid = texture(src, uv); float r = texture(face, uv).g * ${RADIUS.toFixed(3)};
        if (r < .0005) { o = mid; return; }
        vec3 sum = mid.rgb; float all = 1.;
        for (int i = -10; i <= 10; i++) {
            if (i == 0) continue;
            float t = float(i) / 10.; vec3 c = texture(src, uv + dir * t * r).rgb, d = c - mid.rgb;
            float w = exp(-t * t * 2.2 - dot(d, d) * mix(80., 26., smoothing));
            sum += c * w; all += w;
        }
        o = vec4(sum / all, 1.);
    }`,
    mix: `uniform float smoothing, glow, cheeks, lips, eyes, blur;
    // Cerahkan tanpa menukar warna: ketiga-tiga saluran digandakan sama banyak, jadi rona kulit gelap dan cerah kekal.
    vec3 lift(vec3 c, float k) {
        float m = max(max(c.r, c.g), max(c.b, .001)), t = m * k;
        t = t < .8 ? t : .8 + .2 * (1. - exp((.8 - t) / .2));
        return c * max(t, m) / m;
    }
    void main() {
        vec3 c = texture(src, uv).rgb, low = texture(soft, uv).rgb, mark = texture(paint, uv).rgb;
        // Kain, pelitup muka dan tudung yang menutup wajah tidak kemerahan seperti kulit, jadi ia tidak disentuh.
        float red = (low.r - low.g) / (low.r + .05), skin = texture(face, uv).r * smoothstep(.03, .12, red) * smoothstep(0., .1, (low.r - low.b) / (low.r + .05));
        vec3 s = low + (c - low) * (1. - smoothing * .88);
        s = lift(s, 1. + glow * .3);
        s *= mix(vec3(1.), vec3(1.05, .86, .9), cheeks * mark.g);
        c = mix(c, s, skin);
        c = mix(c, lift(c, 1.06) * vec3(1.06, .74, .82), lips * mark.r * .8 * smoothstep(.1, .24, red) * smoothstep(0., .1, (low.r - low.b) / (low.r + .05)));
        c = mix(c, lift(c, 1.3), eyes * mark.b);
        if (blur > 0.) c = mix(texture(back, uv).rgb, c, mix(1., texture(person, uv).r, min(1., blur * 6.)));
        o = vec4(c, 1.);
    }`,
};

const sheet = (width, height) => Object.assign(document.createElement('canvas'), { width, height });

function painter(lost) {
    const canvas = sheet(1, 1);
    const gl = canvas.getContext('webgl2', { alpha: false, antialias: false, preserveDrawingBuffer: true });
    if (! gl) throw new Error('webgl2');
    canvas.addEventListener('webglcontextlost', lost);
    const shader = (type, code) => {
        const made = gl.createShader(type);
        gl.shaderSource(made, code);
        gl.compileShader(made);
        if (! gl.getShaderParameter(made, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(made) ?? 'shader');
        return made;
    };
    const programs = Object.fromEntries(Object.entries(PASSES).map(([name, code]) => {
        const program = gl.createProgram(), places = {};
        gl.attachShader(program, shader(gl.VERTEX_SHADER, VERTEX));
        gl.attachShader(program, shader(gl.FRAGMENT_SHADER, HEAD + code));
        gl.bindAttribLocation(program, 0, 'p');
        gl.linkProgram(program);
        return [name, { program, at: (key) => places[key] ??= gl.getUniformLocation(program, key) }];
    }));
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    gl.enableVertexAttribArray(0);
    gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
    gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, true);
    gl.pixelStorei(gl.UNPACK_ALIGNMENT, 1);

    const texture = () => {
        const made = gl.createTexture();
        gl.bindTexture(gl.TEXTURE_2D, made);
        [[gl.TEXTURE_MIN_FILTER, gl.LINEAR], [gl.TEXTURE_MAG_FILTER, gl.LINEAR], [gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE], [gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE]].forEach(([key, value]) => gl.texParameteri(gl.TEXTURE_2D, key, value));
        return made;
    };
    const input = { src: texture(), person: texture(), face: texture(), paint: texture() }, targets = {};
    const target = (name, [width, height]) => {
        const kept = targets[name] ??= { texture: texture(), frame: gl.createFramebuffer() };
        if (kept.width !== width || kept.height !== height) {
            gl.bindTexture(gl.TEXTURE_2D, kept.texture);
            gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA8, width, height, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
            gl.bindFramebuffer(gl.FRAMEBUFFER, kept.frame);
            gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, kept.texture, 0);
            Object.assign(kept, { width, height });
        }
        return kept;
    };
    const run = (name, to, textures, values = {}) => {
        const { program, at } = programs[name];
        gl.useProgram(program);
        gl.bindFramebuffer(gl.FRAMEBUFFER, to?.frame ?? null);
        gl.viewport(0, 0, to?.width ?? canvas.width, to?.height ?? canvas.height);
        Object.entries(textures).forEach(([key, value], unit) => {
            gl.activeTexture(gl.TEXTURE0 + unit);
            gl.bindTexture(gl.TEXTURE_2D, value);
            gl.uniform1i(at(key), unit);
        });
        Object.entries(values).forEach(([key, value]) => (Array.isArray(value) ? gl.uniform2f(at(key), ...value) : gl.uniform1f(at(key), value)));
        gl.drawArrays(gl.TRIANGLES, 0, 3);
        return to?.texture;
    };
    const upload = (into, source) => {
        gl.activeTexture(gl.TEXTURE0);
        gl.bindTexture(gl.TEXTURE_2D, into);
        if (source.data) gl.texImage2D(gl.TEXTURE_2D, 0, gl.R8, source.width, source.height, 0, gl.RED, gl.UNSIGNED_BYTE, source.data);
        else gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, source);
    };
    const fit = (width, height, edge) => {
        const scale = Math.min(1, edge / Math.max(width, height));
        return [Math.round(width * scale), Math.round(height * scale)];
    };

    return {
        draw(source, width, height, found, look) {
            if (canvas.width !== width || canvas.height !== height) Object.assign(canvas, { width, height });
            const aspect = width / height, blur = found.person ? look.blur * found.sure : 0;
            let { person, src: soft, src: back } = input;
            upload(input.src, source);
            upload(input.face, found.face.skin);
            upload(input.paint, found.face.paint);
            if (blur > 0) {
                upload(input.person, found.person);
                person = run('edge', target('edge', fit(width, height, 1024)), { src: input.src, person }, { px: [1 / 256, 1 / 256] });
                const small = fit(width, height, 720), size = .004 + blur * .034 * Math.min(1, 1 / aspect);
                const first = run('lens', target('lens', small), { src: input.src, person }, { size, aspect });
                back = run('settle', target('settle', small), { src: first }, { size: size * .3, aspect });
            }
            if (found.faces) {
                const small = fit(width, height, 1440), { smoothing } = look;
                const first = run('skin', target('skin1', small), { src: input.src, face: input.face }, { dir: [1, 0], smoothing });
                soft = run('skin', target('skin2', small), { src: first, face: input.face }, { dir: [0, aspect], smoothing });
            }
            const { smoothing, glow, cheeks, lips, eyes } = look;
            run('mix', null, { src: input.src, person, face: input.face, paint: input.paint, soft, back }, { smoothing, glow, cheeks, lips, eyes, blur });
            if (gl.isContextLost()) throw new Error('webgl hilang');
            return canvas;
        },
    };
}

/** Dua topeng wajah. skin: merah ialah kulit, hijau ialah jejari pelicin. paint: merah ialah bibir, hijau pipi, biru mata. */
function masks() {
    const skin = sheet(1, 1), paint = sheet(1, 1), one = sheet(1, 1);
    const [onSkin, onPaint, draft] = [skin, paint, one].map((canvas) => canvas.getContext('2d'));
    return (faces, aspect, edge) => {
        for (const canvas of [skin, paint, one]) if (canvas.width !== edge) Object.assign(canvas, { width: edge, height: edge });
        const ring = (pen, face, points, grow) => {
            const spots = points.map((index) => face[index]);
            const x = spots.reduce((sum, spot) => sum + spot.x, 0) / spots.length, y = spots.reduce((sum, spot) => sum + spot.y, 0) / spots.length;
            pen.beginPath();
            spots.forEach((spot) => pen.lineTo((x + (spot.x - x) * grow) * edge, (y + (spot.y - y) * grow) * edge));
            pen.closePath();
            pen.fill();
        };
        // Beberapa bentuk bertindih memberi tepi yang lembut tanpa penapis kanvas, yang tiada dalam Safari.
        const feather = (pen, face, points, color, from, step, times) => {
            for (let i = 0; i < times; i++) {
                pen.fillStyle = `rgb(${color} / ${1 / (times - i)})`;
                ring(pen, face, points, from - i * step);
            }
        };
        const clean = () => {
            draft.globalCompositeOperation = 'source-over';
            draft.clearRect(0, 0, edge, edge);
        };
        for (const pen of [onSkin, onPaint]) {
            pen.globalCompositeOperation = 'source-over';
            pen.fillStyle = '#000';
            pen.fillRect(0, 0, edge, edge);
            pen.globalCompositeOperation = 'lighter';
        }
        for (const face of faces) {
            const wide = Math.max(Math.hypot(face[454].x - face[234].x, (face[454].y - face[234].y) / aspect), .75 * Math.hypot(face[152].x - face[10].x, (face[152].y - face[10].y) / aspect));
            onSkin.fillStyle = `rgb(0 ${Math.round(Math.min(1, wide * .055 / RADIUS) * 255)} 0)`;
            ring(onSkin, face, OVAL, 1.15);
            clean();
            feather(draft, face, OVAL, '255 0 0', 1, .009, 20);
            draft.globalCompositeOperation = 'destination-out';
            for (const part of [...EYES, ...BROWS, LIPS]) feather(draft, face, part, '0 0 0', 1.45, .023, 20);
            onSkin.drawImage(one, 0, 0);

            clean();
            feather(draft, face, LIPS, '255 0 0', 1.08, .016, 12);
            draft.globalCompositeOperation = 'destination-out';
            feather(draft, face, MOUTH, '0 0 0', 1.12, .02, 6);
            onPaint.drawImage(one, 0, 0);
            clean();
            for (const part of EYES) feather(draft, face, part, '0 0 255', 1.04, .025, 10);
            onPaint.drawImage(one, 0, 0);
            for (const [a, b] of CHEEKS) {
                const x = (face[a].x * .6 + face[b].x * .4) * edge, y = (face[a].y * .6 + face[b].y * .4) * edge, r = wide * .23 * edge;
                onPaint.save();
                onPaint.translate(x, y);
                onPaint.scale(1, aspect);
                const spot = onPaint.createRadialGradient(0, 0, 0, 0, 0, r);
                spot.addColorStop(0, 'rgb(0 255 0)');
                spot.addColorStop(.45, 'rgb(0 150 0)');
                spot.addColorStop(1, 'rgb(0 0 0)');
                onPaint.fillStyle = spot;
                onPaint.fillRect(-r, -r, r * 2, r * 2);
                onPaint.restore();
            }
        }
        return { skin, paint };
    };
}

/** mesin.bin dimampatkan dalam repositori, supaya muat turunnya kecil walaupun hosting tidak memampatkan WebAssembly. */
async function unpack(url) {
    const reply = await fetch(url);
    if (! reply.ok) throw new Error(`mesin ${reply.status}`);
    const packed = await reply.arrayBuffer(), [a, b] = new Uint8Array(packed);
    const plain = a === 0x1f && b === 0x8b ? await new Response(new Blob([packed]).stream().pipeThrough(new DecompressionStream('gzip'))).arrayBuffer() : packed;
    return URL.createObjectURL(new Blob([plain], { type: 'application/wasm' }));
}
async function model(url) {
    const reply = await fetch(url);
    if (! reply.ok) throw new Error(`model ${reply.status}`);
    return new Uint8Array(await reply.arrayBuffer());
}
const pause = () => new Promise((done) => setTimeout(done));

export async function createEngine(lost) {
    const paint = painter(lost), mask = masks(), small = sheet(1, 1), pen = small.getContext('2d', { willReadFrequently: false });
    const [wasmBinaryPath, people, faces] = await Promise.all([unpack(machine), model(peopleModel), model(facesModel)]);
    const make = async (kind, buffer, options) => {
        const start = (delegate) => kind.createFromOptions({ wasmLoaderPath: loader, wasmBinaryPath }, { baseOptions: { modelAssetBuffer: buffer.slice(), delegate }, ...options });
        try { return await start('GPU'); } catch { return start('CPU'); }
    };
    const landmarker = await make(FaceLandmarker, faces, { numFaces: 6, runningMode: 'IMAGE' });
    // Model latar hanya disediakan apabila tetamu menghidupkan latar kabur.
    let segmenter = null, clock = 0, last = null;

    const look = (source, x, y, w, h, edge) => {
        const scale = Math.min(1, edge / Math.max(w, h)), width = Math.round(w * scale), height = Math.round(h * scale);
        if (small.width !== width || small.height !== height) Object.assign(small, { width, height });
        pen.drawImage(source, x, y, w, h, 0, 0, width, height);
        return small;
    };
    const span = (face) => {
        const xs = OVAL.map((index) => face[index].x), ys = OVAL.map((index) => face[index].y);
        return [Math.min(...xs), Math.min(...ys), Math.max(...xs), Math.max(...ys)];
    };
    const size = ([a, b, c, d]) => Math.max(0, c - a) * Math.max(0, d - b);

    function segment(source, width, height, live) {
        let found = { person: null, sure: 0 };
        clock = Math.max(clock + 1, Math.round(performance.now()));
        segmenter.segmentForVideo(look(source, 0, 0, width, height, 512), clock, ({ confidenceMasks }) => {
            const map = confidenceMasks.at(-1), values = map.getAsFloat32Array(), data = new Uint8Array(values.length);
            // Topeng dilembutkan antara bingkai supaya tepinya tidak bergetar.
            const before = live && last?.length === data.length ? last : null;
            let covered = 0;
            for (let i = 0; i < data.length; i++) {
                const value = values[i] * 255;
                data[i] = before ? before[i] * .35 + value * .65 : value;
                if (value > 128) covered++;
            }
            if (live) last = data;
            // Tiada orang dalam gambar: jangan kaburkan semuanya.
            found = { person: { data, width: map.width, height: map.height }, sure: Math.min(1, Math.max(0, (covered / data.length - .015) / .03)) };
        });
        return found;
    }

    return {
        draw: paint.draw,
        async ready(look) {
            if (look.blur > 0) segmenter ??= await make(ImageSegmenter, people, { outputConfidenceMasks: true, outputCategoryMask: false, runningMode: 'VIDEO' });
        },
        /** Pratonton. `kept` ialah wajah daripada bingkai sebelumnya, kerana kedudukannya hampir tidak berubah. */
        watch(source, width, height, wants, kept) {
            // Video dibaca pada saiz sebenarnya. `width` dan `height` ialah saiz pratonton yang lebih kecil.
            const across = source.videoWidth || width, down = source.videoHeight || height;
            const faces = kept?.list ?? (wants.face ? landmarker.detect(look(source, 0, 0, across, down, 512)).faceLandmarks : []);
            const back = wants.blur > 0 && segmenter ? segment(source, across, down, true) : { person: null, sure: 0 };
            return { ...back, list: faces, faces: faces.length, face: mask(faces, width / height, 512) };
        },
        /** Gambar sebenar. Selepas seluruh gambar, ia dicari sebahagian demi sebahagian supaya wajah kecil di belakang turut dijumpai. */
        async study(source, width, height, wants, budget) {
            const faces = [], began = performance.now();
            const add = (list, x, y, w, h) => list.forEach((face) => {
                const moved = face.map((spot) => ({ x: (x + spot.x * w) / width, y: (y + spot.y * h) / height })), box = span(moved);
                const same = faces.some((other) => {
                    const near = span(other), shared = size([Math.max(box[0], near[0]), Math.max(box[1], near[1]), Math.min(box[2], near[2]), Math.min(box[3], near[3])]);
                    return shared > .35 * Math.min(size(box), size(near));
                });
                // Wajah yang terpotong di tepi bahagian akan dijumpai penuh dalam bahagian sebelahnya.
                const cut = (w < width || h < height) && face.some((spot) => spot.x < .005 || spot.y < .005 || spot.x > .995 || spot.y > .995);
                if (! same && ! cut) faces.push(moved);
            });
            const scan = (x, y, w, h) => add(landmarker.detect(look(source, x, y, w, h, 768)).faceLandmarks, x, y, w, h);
            if (wants.face) {
                scan(0, 0, width, height);
                const widest = Math.max(0, ...faces.map((face) => { const [a, , c] = span(face); return c - a; }));
                // Swafoto dekat tidak perlu dicari lagi.
                if (widest < .3) for (const part of [.5, .3]) {
                    const side = Math.max(width, height) * part, w = Math.min(side, width), h = Math.min(side, height);
                    const across = Math.max(1, Math.ceil((width - w) / (w * .66)) + 1), down = Math.max(1, Math.ceil((height - h) / (h * .66)) + 1);
                    for (let n = 0; n < across * down; n++) {
                        if (performance.now() - began > budget) break;
                        // Baris tengah dahulu, kerana di situlah wajah biasanya berada.
                        const row = (Math.floor(down / 2) + Math.ceil(Math.floor(n / across) / 2) * (Math.floor(n / across) % 2 ? -1 : 1) + down) % down;
                        scan(across > 1 ? (n % across) * (width - w) / (across - 1) : 0, down > 1 ? row * (height - h) / (down - 1) : 0, w, h);
                        await pause();
                    }
                }
            }
            const back = wants.blur > 0 && segmenter ? segment(source, width, height, false) : { person: null, sure: 0 };
            return { ...back, list: faces, faces: faces.length, face: mask(faces, width / height, 1024) };
        },
        close() {
            landmarker.close();
            segmenter?.close();
            URL.revokeObjectURL(wasmBinaryPath);
        },
    };
}

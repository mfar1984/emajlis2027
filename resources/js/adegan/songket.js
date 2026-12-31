/** Songket: langsir kain yang dikira oleh GPU, tersingkap ke pelamin. */
export default ({ pentas, $, g, r, ulang, licin, lapis, bucu, bintangN, calm, keadaan }) => {
    $('emas').innerHTML = ulang(26, () => `<i style="--x:${r(0, 104)}%;--s:${r(3, 8)};--m:${r(9, 18)}s;--d:${-r(0, 18)}s;--g:${r(2, 5)}s"><b></b></i>`);
    const hiasPanel = (w, h) => { const c = (m, k) => `M${m + k} ${m}H${w - m - k}v${k / 2}h${k / 2}v${k / 2}h${k / 2}V${h - m - k}h${-k / 2}v${k / 2}h${-k / 2}v${k / 2}H${m + k}v${-k / 2}h${-k / 2}v${-k / 2}h${-k / 2}V${m + k}h${k / 2}v${-k / 2}h${k / 2}Z`;
      return `<path d="${c(1, 22)}" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity=".93" stroke-width="1.8"/><path d="${c(7, 20)}" fill="none" style="stroke:var(--k-line)" stroke-opacity=".5"/><path d="${bintangN(w / 2, 1, 17, 9, 8)}" style="fill:var(--k-line)"/><circle cx="${w / 2}" cy="1" r="6" style="fill:var(--k-door);stroke:var(--k-foil)"/><path d="${bintangN(w / 2, h - 1, 11, 6, 8)}" style="fill:var(--k-line)"/>`; };

    // Langsir songket: kain dikira oleh GPU, dengan lipatan, angin dan kilauan benang emas
    const kain = $('kain'), gl = kain.getContext('webgl', { antialias: true, alpha: true, powerPreference: 'high-performance' });
    let lukisKain = () => {}, buang = () => {};
    if (gl) {
      const VS = `attribute vec2 a; uniform float s, o, t; varying vec2 k; varying vec3 n; varying float z, bukaan;
      const float S = 232.;
      vec3 P(vec2 q){ float b = smoothstep(0., 1., o * 1.35 - (1. - q.y) * .20 - .06), v = q.y;
        float w1 = mix(mix(150., 31., pow(smoothstep(0., .62, v), .85)), 66., smoothstep(.60, 1., v)), W = mix(207., w1, b), N = 7.;
        float A = W / N / 6.2832 * sqrt(2. * (S * S / W / W - 1.)); A = min(A, 11.);
        float f = 6.2832 * N * q.x + .9 * sin(v * 3.4 + t * .55) * (1. - b * .5) + sin(q.x * 9. + v * 2.) * .5;
        float hembus = v * (1. - .6 * b);
        float zz = A * sin(f) + A * .28 * sin(f * 2.3 + v * 5.) + 5.5 * hembus * sin(q.x * 4. + v * 6.5 - t * 1.15) + 2.5 * hembus * sin(q.x * 11. - v * 3. + t * .8);
        float x = -10. + q.x * W + cos(f) * W / N * .16 + q.x * (3.5 * hembus * sin(v * 4. - t * .95) + b * 3. * smoothstep(.62, 1., v) * sin(t * .9));
        return vec3(x, v * 752. - 4., zz); }
      void main(){ vec2 e = vec2(.004, .0); vec3 p = P(a), u = P(a + e.xy) - p, w = P(a + vec2(0., .006)) - p; n = normalize(cross(u, w)); if (s < 0.) n.x = -n.x;
        k = a; z = p.z; bukaan = o; vec2 c = s > 0. ? vec2(p.x, p.y) : vec2(400. - p.x, p.y); gl_Position = vec4(c.x / 200. - 1., 1. - c.y / 370., -p.z / 60., 1.); }`;
      const FS = `precision highp float; varying vec2 k; varying vec3 n; varying float z, bukaan; uniform sampler2D tb, rb; uniform float t;
      float hs(vec2 p){ return fract(sin(dot(p, vec2(12.9898, 78.233))) * 43758.5453); }
      float cahaya(vec3 r){ return .16 + .5 * smoothstep(-.2, 1., r.y * .6 - r.x * .5 + r.z * .3) + 1.5 * pow(max(0., dot(r, normalize(vec3(-.5, .45, .74)))), 9.) + .8 * pow(max(0., dot(r, normalize(vec3(.75, .1, .65)))), 14.); }
      void main(){ vec3 N = normalize(n); N.y = -N.y; if (N.z < 0.) N = -N; float X = k.x * 232., Y = k.y * 752., d = 232. - X, m, jal = 0.;
        if (d < 58.) { m = texture2D(rb, vec2(Y / 34.8, d / 58.)).r; } else { m = texture2D(tb, vec2(X, Y) / 56.).r; if (d < 64.) { m = step(1.2, abs(d - 61.)) * .0 + step(abs(d - 61.), 1.6); } }
        vec2 bn = vec2(X, Y) / .78; float th = sin(bn.x * 3.1416) * sin(bn.y * 3.1416);
        vec3 r = reflect(vec3(0., 0., -1.), normalize(N + vec3(0., th * .10, 0.))); float L = cahaya(r);
        vec3 sutera = mix(vec3(.13, .003, .014), vec3(.62, .03, .06), clamp(L * .62, 0., 1.)) + vec3(1., .32, .22) * pow(clamp(1. - abs(N.z), 0., 1.), 2.5) * .25;
        vec3 emas = mix(vec3(.30, .11, .01), vec3(1., .66, .22), clamp(L * .85, 0., 1.)); emas = mix(emas, vec3(1., .95, .74), smoothstep(1.0, 1.9, L));
        vec2 sel = floor(vec2(X, Y) / 2.2); float h = hs(sel), kl = step(.94, h) * pow(max(0., sin(t * (1.2 + h * 2.) + h * 90.)), 8.) * smoothstep(.5, 1.2, L);
        vec3 c = mix(sutera, emas * (1. + th * .12) + kl * vec3(1., .9, .6), m);
        c *= smoothstep(-13., 5., z) * .72 + .34; c *= mix(.30, 1., smoothstep(.02, .26, k.y)); c *= 1. - .35 * smoothstep(.75, 1.05, k.y);
        gl_FragColor = vec4(pow(c, vec3(.86)), 1.); }`;
      const sh = (j, q) => { const x = gl.createShader(j); gl.shaderSource(x, q); gl.compileShader(x); return x; };
      const p = gl.createProgram(); gl.attachShader(p, sh(gl.VERTEX_SHADER, VS)); gl.attachShader(p, sh(gl.FRAGMENT_SHADER, FS)); gl.linkProgram(p); gl.useProgram(p);
      const NU = 150, NV = 80, V = [], I = []; for (let j = 0; j <= NV; j++) for (let i = 0; i <= NU; i++) { V.push(i / NU, j / NV); if (i && j) { const c = j * (NU + 1) + i; I.push(c, c - 1, c - NU - 1, c - 1, c - NU - 2, c - NU - 1); } }
      gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer()); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(V), gl.STATIC_DRAW); gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, gl.createBuffer()); gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, new Uint16Array(I), gl.STATIC_DRAW);
      const at = gl.getAttribLocation(p, 'a'); gl.enableVertexAttribArray(at); gl.vertexAttribPointer(at, 2, gl.FLOAT, false, 0, 0); gl.enable(gl.DEPTH_TEST);
      const U = Object.fromEntries(['s', 'o', 't', 'tb', 'rb'].map((n) => [n, gl.getUniformLocation(p, n)]));
      const muat = (id, unit) => { const img = $(id), pasang = () => { const c = document.createElement('canvas'); c.width = c.height = 512; const x = c.getContext('2d'); x.imageSmoothingEnabled = false; x.drawImage(img, 0, 0, 512, 512); gl.activeTexture(gl.TEXTURE0 + unit); gl.bindTexture(gl.TEXTURE_2D, gl.createTexture()); gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, true); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, c); gl.generateMipmap(gl.TEXTURE_2D); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR); const e = gl.getExtension('EXT_texture_filter_anisotropic'); if (e) gl.texParameterf(gl.TEXTURE_2D, e.TEXTURE_MAX_ANISOTROPY_EXT, 4); }; if (img.complete && img.naturalWidth) pasang(); else img.addEventListener('load', pasang, { once: true }); };
      muat('tabur', 0); muat('rebung', 1); gl.uniform1i(U.tb, 0); gl.uniform1i(U.rb, 1);
      let dpr = Math.min(devicePixelRatio, 2), o = 0, lalu = 0, masa = 0, jum = 0, bil = 0;
      const ukur = () => { kain.width = kain.offsetWidth * dpr; kain.height = kain.offsetHeight * dpr; gl.viewport(0, 0, kain.width, kain.height); }; new ResizeObserver(ukur).observe(kain); ukur(); buang = () => gl.getExtension('WEBGL_lose_context')?.loseContext();
      lukisKain = (now) => { const beza = Math.min(.05, (now - lalu) / 1000 || 0); lalu = now; if (!calm) masa += beza; jum += beza; if (++bil === 50) { if (jum / bil > .026 && dpr > 1) { dpr = Math.max(1, dpr - .5); ukur(); } jum = bil = 0; }
        o = keadaan(o, beza, 3.6);
        gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT); gl.uniform1f(U.o, o * o * (3 - 2 * o)); gl.uniform1f(U.t, masa); for (const s of [1, -1]) { gl.uniform1f(U.s, s); gl.drawElements(gl.TRIANGLES, I.length, gl.UNSIGNED_SHORT, 0); } };
    }
    const L = Object.fromEntries(['pelamin', 'langsir', 'atas', 'manggar'].map((n) => [n, lapis(n)]));
    const kamera = ({ masuk: g, jalan, now }) => {
      const s = Math.sin(jalan * Math.PI);
      L.pelamin.style.transform = `scale(${1 + g * (.10 + .62 * s)})`;
      L.langsir.style.transform = `scale(${1 + .26 * g})`; L.atas.style.transform = `translateY(${-g * 34}%) scale(${1 + .3 * g})`; L.atas.style.visibility = g > .97 ? 'hidden' : '';
      L.manggar.style.transform = `translateY(${g * 26}%) scale(${1 + .5 * g})`; L.manggar.style.visibility = g > .97 ? 'hidden' : '';
      lukisKain(now);
    };
    return { panel: hiasPanel, alas: true, kamera, buang };
};

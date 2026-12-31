import * as T from 'three';
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
let benih = 11; const r = (a = 0, b = 1) => { benih = benih * 16807 % 2147483647; return a + (b - a) * benih / 2147483647; };

/* ---- Latar: kipas logam yang berlipat, kemudian menjadi logam cair yang mengalir ---- */
const latar = { t: { value: 0 }, b: { value: 0 }, s: { value: 0 }, a: { value: 1 }, g: { value: 0 } };
const frag = `
precision highp float; varying vec2 v; uniform float t, b, s, a, g;
float kipas(vec2 p){ p.y += .115; float d = length(p); float k = atan(p.x, p.y) + b * d * 2.6; float w = abs(fract(k * 32. / 6.28318) - .5) * 2.; w = w * w * (3. - 2. * w); float ring = 0.; for (float i = 0.; i < 3.; i++) ring += smoothstep(.010, .0, abs(d - .205 - i * i * .055 - i * .13)) * .010; return w * d * .034 + ring - .10 * d * d; }
float cair(vec2 p){ vec2 q = p * 1.55 + vec2(.3, s * .55); float T = t * .20;
  for (float i = 1.; i < 5.; i++) q += .62 / i * sin(i * 1.35 * q.yx + vec2(T * (1. + .13 * i) + i * 2.1, T * .8 - i * 1.7));
  return .20 * sin(q.x * 1.9 + q.y * 1.1) + .045 * sin(q.y * 4.2 - q.x * 1.4 + T); }
float H(vec2 p){ float k = smoothstep(0., 1., b * 1.7 - length(p) * .7); return mix(kipas(p), cair(p), k); }
vec3 studio(vec3 n){ vec3 r = reflect(vec3(0., 0., -1.), n);
  float l = .10 + .20 * smoothstep(-1., 1., r.y + .3 * r.x);
  l += .85 * smoothstep(.16, .34, r.x * .75 + r.y * .55) * smoothstep(.92, .62, r.x * .75 + r.y * .55);
  l += .62 * smoothstep(.26, .38, -r.x * .9 + r.y * .1) * smoothstep(.78, .58, -r.x * .9 + r.y * .1);
  l += 1.1 * pow(max(0., dot(r, normalize(vec3(.28, .55, .78)))), 42.);
  vec3 c = mix(vec3(.055, .006, .018), vec3(.40, .10, .10), smoothstep(.08, .38, l));
  c = mix(c, vec3(.86, .44, .32), smoothstep(.34, .72, l)); c = mix(c, vec3(1., .75, .58), smoothstep(.70, 1.08, l)); return mix(c, vec3(1., .97, .90), smoothstep(1.1, 1.6, l)); }
void main(){ vec2 p = (v - .5) * vec2(a, 1.); float e = .0022;
  float h = H(p); vec2 d = vec2(H(p + vec2(e, 0.)) - h, H(p + vec2(0., e)) - h) / e;
  vec3 c = studio(normalize(vec3(-d * mix(1.0, 2.1, smoothstep(.2, 1., b)), 1.)));
  float tengah = exp(-pow(length((p - vec2(0., -.06)) * vec2(1.55, 2.5)) , 2.) * 3.4) * smoothstep(.35, 1., b) * (1. - g);
  c *= mix(1., .11, tengah); c *= mix(.92, .74, g * b); c *= 1. - .55 * smoothstep(.35, .85, length(p * vec2(1.2, .95)));
  gl_FragColor = vec4(pow(c, vec3(.92)), 1.); }`;

function mula(kanvas, bekas, keadaan) {
  const R = new T.WebGLRenderer({ canvas: kanvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
  R.toneMapping = T.ACESFilmicToneMapping; R.toneMappingExposure = 1.05;
  let dpr = Math.min(devicePixelRatio, 2); R.autoClear = false;
  const lat = new T.Scene(), kosong = new T.Camera();
  lat.add(new T.Mesh(new T.PlaneGeometry(2, 2), new T.ShaderMaterial({ uniforms: latar, depthTest: false, depthWrite: false, toneMapped: false, vertexShader: 'varying vec2 v; void main(){ v = uv; gl_Position = vec4(position.xy, 0., 1.); }', fragmentShader: frag })));
  const S = new T.Scene(), K = new T.PerspectiveCamera(32, 1, .1, 60); K.position.z = 12;

  /* Studio cahaya yang dipantulkan oleh logam */
  const bilik = new T.Scene(); bilik.add(new T.Mesh(new T.SphereGeometry(20, 24, 16), new T.MeshBasicMaterial({ color: 0x4a1a1c, side: T.BackSide })));
  for (const [x, y, z, w, h, c, k] of [[-6, 7, 6, 7, 4, 0xfff0dc, 8], [8, 3, 3, 1.4, 9, 0xffc7a6, 8], [-9, -1, 2, 2.6, 9, 0xffe0cc, 6], [6, -4, 7, 3, 3, 0xffd2bd, 5], [0, 10, -2, 9, 1.6, 0xffffff, 7], [2, -8, 5, 7, 1.2, 0xff8a6a, 3], [4, 5, 9, 2, 2, 0xffffff, 10], [-3, 0, 12, .5, 7, 0xffffff, 4]]) {
    const m = new T.Mesh(new T.PlaneGeometry(w, h), new T.MeshBasicMaterial({ color: new T.Color(c).multiplyScalar(k), side: T.DoubleSide })); m.position.set(x, y, z); m.lookAt(0, 0, 0); bilik.add(m);
  }
  S.environment = new T.PMREMGenerator(R).fromScene(bilik, .015).texture;
  const cahaya = new T.DirectionalLight(0xfff0dd, 2.2); cahaya.position.set(-3, 5, 6); S.add(cahaya);
  const logam = (c, k, lain) => new T.MeshStandardMaterial({ color: c, metalness: 1, roughness: k, ...lain });
  const M = { ros: logam(0xe08a72, .24, { vertexColors: true, side: 2 }), cham: logam(0xf3cda2, .22, { vertexColors: true, side: 2 }), wain: logam(0x9c3340, .25, { vertexColors: true, side: 2 }), daun: logam(0xe9b98a, .27, { side: 2 }), emas: logam(0xf0bd7d, .12), rose: logam(0xf5a792, .13), krom: logam(0xf5e6dc, .06), permata: logam(0xffffff, .02, { flatShading: true, envMapIntensity: 3.4, emissive: 0xffe9e2, emissiveIntensity: .12 }) };

  /* Mawar: setiap kelopak dibengkokkan sendiri */
  const mawar = (n, mekar) => {
    const P = [], C = [], I = [], NU = 11, NV = 10;
    for (let i = 0; i < n; i++) {
      const t = i / (n - 1), th = i * 2.39996 + r(-.15, .15), buka = (-6 + 90 * t ** 1.15 * mekar) * Math.PI / 180 + r(-.05, .05), pan = .42 + .4 * t, lebar = .36 + .72 * t, ker = .1 + .8 * t, fa = r(0, 6), o = P.length / 3;
      let R0 = .012 + .17 * t, z = .16 - .26 * t;
      for (let j = 0; j < NV; j++) {
        const q = j / (NV - 1), w = lebar * Math.sin(Math.PI * Math.min(.985, .12 + .8 * q ** .9)) ** .62;
        for (let k = 0; k < NU; k++) {
          const u = k / (NU - 1) * 2 - 1, g = th + Math.max(-1.75, Math.min(1.75, u * w / Math.max(R0, .16) * .5));
          const rr = R0 + .01 * pan * Math.sin(u * 5 + fa) * q * q + .05 * pan * u * u * q * Math.sin(buka);
          P.push(rr * Math.cos(g), rr * Math.sin(g), z - .1 * pan * Math.abs(u) ** 2.6 * q ** 3 + .015 * pan * Math.sin(u * 7 + fa * 2) * q ** 3);
          const c = .10 + .9 * Math.min(1, q * 1.25) ** 1.5; C.push(c, c * (.75 + .25 * q), c * (.72 + .28 * q));
          if (j && k) { const a = o + j * NU + k; I.push(a, a - 1, a - NU, a - 1, a - NU - 1, a - NU); }
        }
        const le = buka * (.25 + .75 * q) + ker * Math.max(0, q - .62) ** 1.6 * 7; R0 += Math.sin(le) * pan / (NV - 1); z += Math.cos(le) * pan / (NV - 1);
      }
    }
    const G = new T.BufferGeometry(); G.setAttribute('position', new T.Float32BufferAttribute(P, 3)); G.setAttribute('color', new T.Float32BufferAttribute(C, 3)); G.setIndex(I); G.computeVertexNormals(); return G;
  };
  const GM = [mawar(40, 1), mawar(34, .85), mawar(26, .62)];
  /* Ranting daun */
  const ranting = (n, L, W, lentur) => {
    const P = [], I = []; let x = 0, y = 0, a = 0;
    const helai = (x, y, a, L, W, z) => { const o = P.length / 3; let g = a, px = x, py = y; for (let j = 0; j <= 9; j++) { const t = j / 9, w = W * Math.sin(Math.PI * Math.min(.995, t ** .8)) ** .85, zz = z + .14 * L * Math.sin(Math.PI * t); for (const u of [-1, 0, 1]) { P.push(px + Math.cos(g) * w * u, py - Math.sin(g) * w * u, zz + Math.abs(u) * w * .5); if (j && u > -1) { const k = P.length / 3 - 1; I.push(k, k - 1, k - 3, k - 1, k - 4, k - 3); } } px += Math.sin(g) * L / 9; py += Math.cos(g) * L / 9; g += .05; } return o; };
    for (let i = 0; i < n; i++) { x += Math.sin(a) * 1.3 / n; y += Math.cos(a) * 1.3 / n; a += lentur / n; const k = 1 - .45 * i / n; for (const q of [-1, 1]) helai(x, y, a + q * (.85 - .3 * i / n), L * k, W * k, r(0, .05)); }
    helai(x, y, a, L * .6, W * .6, 0); const G = new T.BufferGeometry(); G.setAttribute('position', new T.Float32BufferAttribute(P, 3)); G.setIndex(I); G.computeVertexNormals(); return G;
  };
  const GD = [ranting(7, .42, .1, .5), ranting(9, .34, .06, -.6)];

  /* Sepasang cincin yang bertaut */
  const cincin = () => {
    const g = new T.Group(), A = new T.Group(), B = new T.Group(), ban = new T.TorusGeometry(1, .105, 24, 120);
    const a = new T.Mesh(ban, M.emas); a.scale.z = 2; A.add(a);
    const b = new T.Mesh(ban, M.rose); b.scale.z = 1.7; B.add(b);
    const N = 40, batu = new T.InstancedMesh(new T.OctahedronGeometry(.072, 1), M.permata, N), manik = new T.InstancedMesh(new T.SphereGeometry(.022, 8, 6), M.krom, N * 2), o = new T.Object3D();
    for (let i = 0; i < N; i++) { const q = i / N * 6.28319; o.position.set(Math.cos(q) * 1.095, Math.sin(q) * 1.095, 0); o.rotation.set(q, q * 2, 0); o.updateMatrix(); batu.setMatrixAt(i, o.matrix); for (const s of [0, 1]) { const w = q + .078; o.position.set(Math.cos(w) * 1.1, Math.sin(w) * 1.1, s ? .065 : -.065); o.updateMatrix(); manik.setMatrixAt(i * 2 + s, o.matrix); } }
    B.add(batu, manik); A.position.x = -.5; B.position.x = .5; A.rotation.set(.25, .5, 0); B.rotation.set(-1.0, -.55, .2); g.add(A, B); g.userData = { A, B }; return g;
  };

  const dunia = new T.Group(); S.add(dunia); const bunga = [];
  const letak = (jenis, x, y, z, saiz, putar, lama = 0) => { // x: -1..1 ikut lebar skrin, y: dalam unit skrin
    const m = new T.Mesh(jenis[0] === 'd' ? GD[+jenis[1]] : GM[+jenis[1]], jenis[0] === 'd' ? M[jenis[2] === 'w' ? 'rose' : 'daun'] : M[{ r: 'ros', c: 'cham', w: 'wain' }[jenis[2]]]);
    dunia.add(m); bunga.push({ m, x, y, z, saiz, putar, lama, f: r(0, 6), daun: jenis[0] === 'd' });
  };
  const jambangan = (q, y, s = 1, L = 0) => { // q: sisi, -1 kiri, 1 kanan
    for (const [d, a, k] of [['d0', -.15, 1.05], ['d1', .25, 1.1], ['d0w', .75, 1], ['d1', 1.15, .95], ['d0', -.55, .8]]) letak(d, q * .98, y - .02, -.5, k * s, -q * a * 1 , L);
    letak('m0r', q * .92, y, .1, 1.02 * s, .3, L + .1); letak('m1c', q * .38, y - .055, -.05, .62 * s, 1.3, L + .3); letak('m2w', q * .86, y + .115, -.15, .56 * s, 2.2, L + .4); letak('m2c', q * .52, y + .055, -.25, .36 * s, .4, L + .55); letak('m1w', q * .12, y - .09, -.3, .40 * s, 2, L + .6);
  };
  jambangan(-1, -.40); jambangan(1, -.40, 1, .15);
  let sisi = 1; const tengah = []; for (let i = 1; i < 6; i++) { const n = bunga.length; letak('d0', sisi * 1, -i, -.6, 1, -sisi * .5); letak('d1w', sisi * 1, -i, -.6, 1, -sisi * 1.2); letak('m0' + 'crw'[i % 3], sisi * .95, -i, -.2, .8, i); letak('m2' + 'wcr'[i % 3], sisi * .42, -i - .05, -.4, .42, i * 2); tengah.push([n, bunga.length, i]); sisi *= -1; }
  const hujung = bunga.length; jambangan(-1, -.40); jambangan(1, -.40);
  const pasangan = [cincin(), cincin()]; pasangan.forEach((c) => dunia.add(c));
  const bebola = Array.from({ length: 16 }, (_, i) => { const m = new T.Mesh(new T.SphereGeometry(1, 28, 20), [M.krom, M.emas, M.rose][i % 3]); S.add(m); return { m, x: r(-1, 1), y: r(), z: r(-2.5, .8), k: r(.03, .12), f: r(0, 6), v: r(.012, .03) }; });

  let W = 0, H = 0, VH = 6.88, HW = 1.6, buka = 0;
  const ukur = () => { W = bekas.clientWidth; H = bekas.clientHeight; R.setPixelRatio(dpr); R.setSize(W, H, false); K.aspect = W / H; K.updateProjectionMatrix(); latar.a.value = W / H; HW = VH / 2 * K.aspect; };
  new ResizeObserver(ukur).observe(bekas); ukur();
  const licin = (t) => { t = Math.min(1, Math.max(0, t)); return t * t * (3 - 2 * t); }, lantun = (t) => { t = Math.min(1, Math.max(0, t)); return 1 + 2.2 * (t - 1) ** 3 + 1.2 * (t - 1) ** 2; };
  let masa = 0, lalu = 0, kini = 0, jum = 0, bil = 0;
  const lukis = (now, skrol, akhir) => {
    const beza = Math.min(.05, (now - lalu) / 1000 || 0); lalu = now; if (!calm) masa += beza;
    jum += beza; if (++bil === 50) { if (jum / bil > .026 && dpr > 1) { dpr = Math.max(1, dpr - .5); ukur(); } jum = bil = 0; }
    buka = keadaan(buka, beza, 3.4);
    kini += (skrol - kini) * (calm ? 1 : .16); const p = kini / H, hab = akhir / H, dekat = Math.min(p, hab - p), g = licin(dekat);
    latar.t.value = masa; latar.b.value = licin(buka * 1.15); latar.s.value = p; latar.g.value = g; dunia.position.y = p * VH;
    const s0 = Math.min(1.12, HW / 1.55);
    bunga.forEach((b, i) => { const akh = i >= hujung, tg = tengah.find(([a, z]) => i >= a && i < z); const y = akh ? b.y - hab : tg ? b.y / 6 * hab + (b.y + tg[2]) : b.y; b.m.visible = Math.abs(y * VH + dunia.position.y) < VH * .85; if (!b.m.visible) return;
      const jauh = Math.abs(y * VH + dunia.position.y) / VH, m = akh || tg ? licin((.85 - jauh) / .4) : .62 + .38 * lantun((buka - .25 - b.lama * .3) / .5);
      b.m.position.set(b.x * HW, y * VH, b.z); b.m.scale.setScalar(b.saiz * s0 * m); const a = Math.sin(masa * .7 + b.f);
      if (b.daun) b.m.rotation.set(-.25 + a * .08, a * .18, b.putar + a * .06); else b.m.rotation.set(-.32 + a * .16, -b.x * .35 + Math.cos(masa * .55 + b.f) * .24, b.putar + (1 - m) * -2.4 + masa * .05); });
    pasangan.forEach((c, i) => { const y = i ? .235 - hab : .235, m = i ? licin(1.2 - Math.abs(p - hab) * 1.6) : lantun((buka - .18) / .6); c.visible = m > .01 && Math.abs(y * VH + dunia.position.y) < VH; const k = (1 - m) * 9; c.position.set(0, y * VH - (1 - m) * 1.2, -(1 - Math.min(1, m)) * 3); c.scale.setScalar(Math.max(.001, .86 * s0 * m)); c.rotation.set(.12 * Math.sin(masa * .6), masa * .5 + k, .1 * Math.sin(masa * .43)); c.userData.A.rotation.z = masa * .3; c.userData.B.rotation.z = .2 - masa * .24; });
    bebola.forEach((b) => { const y = ((b.y + masa * b.v + p * .35) % 1) * 1.3 - .65; b.m.position.set(b.x * HW * 1.05 + Math.sin(masa * .4 + b.f) * .15, y * VH, b.z); b.m.scale.setScalar(b.k * licin(buka * 2 + .001)); });
    K.position.x = Math.sin(masa * .23) * .22; K.position.y = Math.sin(masa * .31) * .12; K.lookAt(0, 0, 0);
    R.clear(); R.render(lat, kosong); R.render(S, K);
  };
  return { lukis, buang: () => { R.dispose(); R.forceContextLoss(); } };
}

/** Mawar Metalik: logam cair, sepasang cincin dan mawar logam, dilukis terus oleh GPU. */
export default ({ pentas, $, bucu, keadaan }) => {
    const { lukis, buang } = mula($('kanvas'), pentas.parentElement, keadaan);
    const panel = (w, h) => `<defs><linearGradient id="logam" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#fff1e6"/><stop offset=".22" style="stop-color:var(--k-line)"/><stop offset=".45" stop-color="#ffe3d0"/><stop offset=".7" style="stop-color:color-mix(in srgb, var(--k-line), #3a0d15 40%)"/><stop offset="1" stop-color="#ffd9bf"/></linearGradient></defs><path d="${bucu(w, h, 20, 2)}" style="fill:var(--k-paper)" fill-opacity=".88" stroke="url(#logam)" stroke-width="4"/><path d="${bucu(w, h, 18, 10)}" fill="none" stroke="url(#logam)" stroke-width="1"/>`;

    return { panel, buang, kamera: ({ now, skrol, akhir }) => lukis(now, skrol, akhir) };
};

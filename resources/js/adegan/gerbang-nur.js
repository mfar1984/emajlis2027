/** Gerbang Nur: pintu mashrabiya, halaman masjid, pancuran dan merpati. */
export default ({ pentas, $, g, r, ulang, licin, lapis, bucu, bintangN, calm, keadaan }) => {
    $('burung').innerHTML = ulang(7, (i) => `<i style="--y:${r(120, 330)};--s:${r(20, 46)};--m:${r(17, 30)}s;--d:${-r(0, 30)}s;--k:${r(.55, .8)}s"><b></b></i>`);
    $('lepas').innerHTML = [[-250, -330, 80, -1], [230, -380, 92, 1], [-120, -470, 70, -1], [150, -500, 64, 1], [300, -190, 74, 1], [-310, -150, 66, -1]].map(([x, y, s, c], i) => `<i style="--x:${x};--y:${y};--s:${s};--c:${c};--d:${1 + i * .22}s;--k:${.42 + i * .03}s"><b></b></i>`).join('');
    $('kelopak').innerHTML = ulang(12, () => `<i style="--x:${r(-10, 90)}%;--s:${r(9, 17)};--m:${r(10, 19)}s;--d:${-r(0, 19)}s"><img src="${g('kelopak')}" alt=""></i>`);
    $('debu').innerHTML = ulang(22, () => `<i style="--x:${r(4, 90)}%;--y:${r(20, 92)}%;--s:${r(2, 6)};--m:${r(5, 10)}s;--d:${-r(0, 12)}s"><img src="${g('debu')}" alt=""></i>`);
    const hiasPanel = (w, h) => `<path d="${bucu(w, h, 26, 1)}" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity=".95" stroke-width="1.6"/><path d="${bucu(w, h, 24, 8)}" fill="none" style="stroke:var(--k-line)" stroke-opacity=".5"/>${[[8, 8], [w - 8, 8], [8, h - 8], [w - 8, h - 8]].map(([x, y]) => `<path d="${bintangN(x, y, 6, 4, 8)}" style="fill:var(--k-line)"/>`).join('')}<path d="${bintangN(w / 2, 1, 17, 12.5, 12)}" style="fill:var(--k-button);stroke:var(--k-line)" stroke-width="2"/><circle cx="${w / 2}" cy="1" r="4.5" fill="#f0cd84"/>`;
    // Pancuran: titisan melengkung dari puncak ke kolam
    const air = $('air'), cx = air.getContext('2d'); air.width = 360; air.height = 270; cx.scale(3, 3); cx.lineCap = 'round';
    const titis = Array.from({ length: 170 }, (_, i) => ({ a: (i % 14) / 14 * Math.PI * 2, b: r(-.06, .06), v: r(.94, 1.06), t: r(0, 1), dua: i % 3 === 0 }));
    const lukisAir = (now) => {
      cx.clearRect(0, 0, 120, 90);
      for (const d of titis) {
        const T = d.dua ? .8 : 1.15, t = ((now / 1000 / T + d.t) % 1) * T, f = (t) => { const j = (d.dua ? 13 : 33) * d.v * t, naik = d.dua ? 26 : 46; return [60 + Math.cos(d.a + d.b) * j, (d.dua ? 40 : 32) + Math.sin(d.a + d.b) * j * .22 - naik * t + (d.dua ? 62 : 78) * t * t]; };
        const [x, y] = f(t), [u, w] = f(Math.max(0, t - .045)); cx.strokeStyle = `rgba(255,255,255,${.85 - .35 * t / T})`; cx.lineWidth = d.dua ? .7 : .95; cx.beginPath(); cx.moveTo(u, w); cx.lineTo(x, y); cx.stroke();
      }
    };
    const L = Object.fromEntries(['langit', 'awan', 'burung', 'masjid', 'halaman', 'bingkai', 'pelita', 'bunga'].map((n) => [n, lapis(n)]));
    const kamera = ({ masuk: g, jalan, now }) => {
      const s = Math.sin(jalan * Math.PI);
      L.bingkai.style.transform = `scale(${1 + 1.5 * g})`; L.bingkai.style.opacity = 1 - licin((g - .55) / .4); L.bingkai.style.visibility = g > .96 ? 'hidden' : '';
      L.bunga.style.transform = `scale(${1 + 1.1 * g})`; L.bunga.style.opacity = 1 - licin((g - .6) / .37); L.bunga.style.visibility = g > .97 ? 'hidden' : '';
      L.pelita.style.transform = `translateY(${-g * 46}%) scale(${1 + .8 * g})`; L.pelita.style.visibility = g > .97 ? 'hidden' : '';
      L.halaman.style.transform = `scale(${1 + g * (.10 + .75 * s)})`; L.masjid.style.transform = `scale(${1 + g * (.06 + .42 * s)})`;
      L.langit.style.transform = `translateY(${-jalan * 3}%) scale(${1 + .06 * g})`; L.awan.style.transform = `scale(${1 + .15 * g * s})`;
      if (!calm || !lukisAir.siap) { lukisAir(calm ? 900 : now); lukisAir.siap = 1; }
    };
    return { panel: hiasPanel, kamera };
};

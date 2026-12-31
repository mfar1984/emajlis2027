/** Malam Firdaus: gerbang emas, masjid di tepi kolam, bulan dan mawar. */
export default ({ pentas, $, g, r, ulang, licin, lapis, bucu, bintangN, calm, keadaan }) => {
    $('bintang').insertAdjacentHTML('beforeend', ulang(26, () => `<i style="--x:${r(6, 92)}%;--y:${r(2, 58)}%;--s:${r(6, 17)};--t:${r(1.4, 3.6)}s;--d:${-r(0, 4)}s"><img src="${g('bintang')}" alt=""></i>`));
    $('debu').innerHTML = ulang(22, () => `<i style="--x:${r(8, 90)}%;--s:${r(4, 11)};--t:${r(9, 19)}s;--d:${-r(0, 19)}s"><img src="${g('debu')}" alt=""></i>`);

    // Rumpun bunga: [gambar, x, y, saiz, putar]. Paksi setiap gambar datang daripada fail lukisan.
    const G = { 'mawar-1': [157.3, 48, 54.6, 1.05], 'mawar-2': [147.3, 55.5, 54.6, 1.05], 'mawar-3': [120.5, 38.1, 58.9, 1.03], melur: [73.6, 49.6, 49.7, 1], 'daun-1': [78.8, 42.3, 99.7, 1.92], 'daun-2': [70.9, 70.9, 99.7, 2.1], 'daun-3': [65, 45.7, 99.7, 2.2] };
    const rumpun = [['daun-1', 40, 705, 1.0, -14], ['daun-2', 34, 705, 1.05, 12], ['daun-3', 62, 712, .95, 34], ['daun-1', 84, 722, .95, 58], ['daun-2', 96, 728, .95, 84], ['daun-3', 16, 690, .85, -26], ['daun-2', 104, 734, .8, 62], ['daun-1', 20, 660, .7, 4],
      ['melur', 118, 716, .52, 0], ['melur', 74, 640, .5, 20], ['melur', 134, 733, .4, 50], ['mawar-3', 22, 640, .46, 30], ['mawar-2', 96, 690, .46, 60], ['mawar-3', 112, 742, .5, 200], ['melur', 58, 662, .42, 60], ['mawar-1', 42, 706, .82, 10]];
    const lukis = (cermin) => rumpun.map(([n, x, y, z, a], i) => { const [w, px, py, h] = G[n], W = w * z, H = W * ({ 'mawar-1': .9, 'mawar-2': .95, 'mawar-3': 1.03, melur: 1, 'daun-1': 1.77, 'daun-2': 1.97, 'daun-3': 2.17 })[n]; if (cermin) { x = -x; a = -a; }
      return `<div class="b" style="--x:${x - W * px / 100};--y:${y - H * py / 100};--w:${W};--px:${px}%;--py:${py}%;--a:${a}deg;--g:${n[0] === 'd' ? 3.2 : 2.2}deg;--t:${3 + (i * 7 % 5) * .5}s;--d:${-i * .6}s"><img src="${g(`${n}`)}" alt=""></div>`; }).join('');
    $('bunga').innerHTML = `<div class="rumpun" style="transform-origin:calc(20*var(--q)) calc(740*var(--q))">${lukis(false)}</div><div class="rumpun kn" style="transform-origin:calc(-20*var(--q)) calc(740*var(--q))">${lukis(true)}</div>`;

    const bintang8 = (x, y, s) => [0, 45].map((a) => `<rect x="${x - s}" y="${y - s}" width="${2 * s}" height="${2 * s}" transform="rotate(${a} ${x} ${y})"/>`).join('');
    const hiasPanel = (w, h) => `<path d="${bucu(w, h, 24, 1)}" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity=".86" stroke-width="1.6"/><path d="${bucu(w, h, 22, 8)}" fill="none" style="stroke:var(--k-line)" stroke-opacity=".55"/><g style="fill:var(--k-line)">${[[7, 7], [w - 7, 7], [7, h - 7], [w - 7, h - 7]].map(([x, y]) => bintang8(x, y, 3.6)).join('')}</g><g style="fill:var(--k-door);stroke:var(--k-line)" stroke-width="1.4">${bintang8(w / 2, 1, 10)}${bintang8(w / 2, h - 1, 7)}</g><g style="fill:var(--k-line)">${bintang8(w / 2, 1, 3.6)}</g>`;
    // Kamera: masuk melalui gerbang, berjalan ke masjid, dan keluar semula di hujung kad
    const L = Object.fromEntries(['langit', 'roset', 'bulan', 'masjid', 'gelap', 'bingkai', 'pelita', 'bunga', 'bintang'].map((n) => [n, lapis(n)]));
    const kamera = ({ masuk: g, jalan }) => {
      L.bingkai.style.transform = `scale(${1 + 1.7 * g})`; L.bingkai.style.opacity = 1 - licin((g - .55) / .4); L.bingkai.style.visibility = g > .96 ? 'hidden' : '';
      L.bunga.style.transform = `translateY(${g * 34}%) scale(${1 + .9 * g})`; L.bunga.style.visibility = g > .97 ? 'hidden' : ''; L.bunga.style.opacity = 1 - licin((g - .6) / .37);
      L.pelita.style.transform = `translateY(${-g * 46}%) scale(${1 + .8 * g})`; L.pelita.style.visibility = g > .97 ? 'hidden' : '';
      L.masjid.style.transform = `translateY(${g * (5 - 9 * Math.sin(jalan * Math.PI * 3) ** 2)}%) scale(${1 + .42 * g + .22 * g * Math.sin(jalan * Math.PI)})`;
      L.bulan.style.transform = `translate(${g * (24 - 48 * jalan)}%, ${-g * 9}%) scale(${1 + .25 * g})`;
      L.roset.style.transform = `translateY(${g * 7}%) scale(${1 + .28 * g})`; L.roset.style.opacity = .75 + .25 * g;
      L.langit.style.transform = `translateY(${-jalan * 9}%) scale(${1 + .08 * g})`; L.bintang.style.transform = `translateY(${-jalan * 5}%)`;
      L.gelap.style.opacity = .22 * g;
    };
    return { panel: hiasPanel, kamera };
};

/** Putih gading: bunga kertas dengan cahaya matahari yang beralih. */
export default ({ pentas, $, g, r, ulang, licin, lapis, bucu, bintangN, calm, keadaan }) => {
    const SISI = [[1.05, 0], [2.05, 1], [3.0, 0], [3.95, 1], [4.9, 0]];
    $('sisi').innerHTML = SISI.map(([, k]) => `<div class="sisi${k ? ' kn' : ''}" style="${k ? 'right' : 'left'}:0"><div class="siri" data-siri="sisi${k + 1}"></div></div>`).join('');
    pentas.querySelectorAll('[data-siri]').forEach((e) => { e.innerHTML = ['b0', 'b1', 'b2', '0', '1', '2'].map((k) => `<img src="${g(`${e.dataset.siri}-${k}`)}" alt="">`).join(''); });
    $('helaian').innerHTML = ulang(7, () => `<i style="--x:${r(-6, 88)}%;--s:${r(13, 22)};--m:${r(13, 22)}s;--d:${-r(0, 22)}s"><img src="${g('helaian')}" alt=""></i>`);
    $('debu').innerHTML = ulang(20, () => `<i style="--x:${r(6, 92)}%;--y:${r(10, 92)}%;--s:${r(2, 4.5)};--m:${r(5, 10)}s;--d:${-r(0, 12)}s"></i>`);
    const hiasPanel = (w, h) => `<rect x="10" y="10" width="${w - 20}" height="${h - 20}" fill="none" style="stroke:var(--k-line)" stroke-width="1.2"/><rect x="14" y="14" width="${w - 28}" height="${h - 28}" fill="none" style="stroke:var(--k-line)" stroke-opacity=".45"/>`;
    const siri = [...pentas.querySelectorAll('.siri')].map((e) => [...e.children]), sisi = [...pentas.querySelectorAll('.sisi')], hl = [2, 1, 0].map((k) => lapis('h' + k)), gelang = lapis('gelang');
    const kamera = ({ masuk: g, jalan, now, skrin }) => {
      // Matahari beralih perlahan: tiga cahaya dicampur supaya bayang benar-benar bergerak
      const p = calm ? 0 : Math.sin(now / 3400), w = [1 - Math.abs(p), Math.max(0, -p), Math.max(0, p)];
      siri.forEach((m) => m.forEach((i, k) => { i.style.opacity = (k === 3 ? 1 : w[k % 3]).toFixed(3); }));
      const s = Math.sin(jalan * Math.PI); hl.forEach((e, k) => { e.style.transform = `scale(${1 + g * [.02, .07, .14][k] + s * [.02, .05, .10][k]}) translateY(${Math.sin(now / 4200 + k) * .25 * (k + 1)}%)`; });
      gelang.style.transform = `scale(${1 + 1.25 * g}) rotate(${-7 * g + Math.sin(now / 3100) * .8}deg)`; gelang.style.opacity = 1 - licin((g - .5) / .42); gelang.style.visibility = g > .95 ? 'hidden' : '';
      const H = pentas.parentElement.offsetHeight; sisi.forEach((e, k) => { const y = (SISI[k][0] - skrin) * 1.18 + .30; e.style.visibility = Math.abs(y) < 1.3 ? '' : 'hidden'; e.style.transform = `translate3d(0, ${(y * H).toFixed(1)}px, 0)`; });
    };
    return { panel: hiasPanel, alas: true, kamera };
};

/** Wisteria: berjalan melalui terowong bunga menuju gazebo. */
export default ({ pentas, $, g, r, ulang, licin, lapis, bucu, bintangN, calm, keadaan }) => {
    $('bintik').innerHTML = ulang(16, () => `<i style="--x:${r(-4, 94)}%;--y:${r(0, 62)}%;--s:${r(10, 44)};--m:${r(4, 9)}s;--d:${-r(0, 9)}s"></i>`);
    $('kelopak').innerHTML = ulang(24, () => `<i style="--x:${r(0, 118)}%;--s:${r(7, 15)};--m:${r(9, 18)}s;--d:${-r(0, 18)}s"><img src="${g('kelopak')}" alt=""></i>`);
    const sayap = (i, a, b) => `<svg viewBox="0 0 50 86"><defs><radialGradient id="w${i}" cx="0" cy=".5" r="1.05"><stop offset="0" stop-color="#fff"/><stop offset=".45" stop-color="${a}"/><stop offset=".85" stop-color="${b}"/><stop offset="1" stop-color="#2c1650"/></radialGradient></defs><path d="M1 44C6 14 28 0 44 4 54 10 44 40 24 46 42 48 46 66 34 78 20 88 6 70 1 48Z" fill="url(#w${i})"/><path d="M2 44C14 30 28 16 42 9M2 45C16 38 30 34 42 27M2 47C12 54 24 62 34 74M2 47C14 50 28 54 38 62" stroke="#2c165066" fill="none"/></svg>`;
    $('rama').innerHTML = [[150, 20, 19, 0], [400, 26, 24, 1], [270, 15, 27, 0], [520, 18, 21, 1]].map(([y, s, m, w], i) => `<i style="--y:${y};--s:${s};--m:${m}s;--d:${-i * 6.5 - 2}s;--k:${.24 + i * .05}s"><b>${sayap(i, w ? '#f0c4ff' : '#a9b6ff', w ? '#9b4fd0' : '#4a5fd8').repeat(2)}</b></i>`).join('');
    // Tirai: dua baris tandan bunga yang terkuak ke sisi, dan sebahagiannya kekal berayun di bucu
    const jurai = [];
    for (let i = 0; i < 8; i++) { const x = -52 + i * 57, kiri = i < 4; jurai.push([x + r(-8, 8), 215 + r(-30, 30), 118, i % 4, kiri ? -260 : 260, 120, Math.abs(i - 3.5) * .1, 1, 'jauh']); }
    for (let i = 0; i < 9; i++) { const x = -54 + i * 51, kiri = i < 4.5, k = kiri ? i : 8 - i; jurai.push([x + r(-6, 6), -52 + r(-26, 14), 110, (i * 3 + 1) % 4, (kiri ? -1 : 1) * (6 + k * 47), -64 - k * 34, .25 - k * .05, .92, '']); }
    $('tirai').innerHTML = jurai.map(([x, y, w, n, tx, ty, l, z, c], i) => `<i class="${c}" style="--x:${x};--y:${y};--w:${w};--tx:${tx};--ty:${ty};--l:${l}s;--z:${z};--m:${r(2.8, 4.8)}s;--d:${-r(0, 4)}s"><img src="${g(`jurai${n}`)}" alt=""></i>`).join('');
    const hiasPanel = (w, h) => { const daun = (x, y, a, s) => `<g transform="translate(${x} ${y}) rotate(${a}) scale(${s})"><path d="M0 0C10 3 20 3 30 0" stroke="#5d8a3c" stroke-width="1.4" fill="none"/>${[6, 13, 20, 27].map((p, i) => `<ellipse cx="${p}" cy="${i % 2 ? 6 : -3}" rx="5.5" ry="2.6" transform="rotate(${i % 2 ? 40 : -40} ${p} ${i % 2 ? 6 : -3})" fill="#7ba653"/>`).join('')}</g>`;
      const bunga = (x, y, n) => Array.from({ length: n }, (_, i) => { const t = i / n, s = (i % 3 - 1) * 5.5 * (1 - t); return `<circle cx="${(x + s).toFixed(1)}" cy="${(y + t * n * 2.1).toFixed(1)}" r="${(4.4 - 2.4 * t).toFixed(1)}" fill="${['#b79be6', '#8b63cf', '#d5c2f3'][i % 3]}"/>`; }).join('');
      return `<rect x="1" y="1" width="${w - 2}" height="${h - 2}" rx="34" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity=".95" stroke-width="1.5"/><rect x="8" y="8" width="${w - 16}" height="${h - 16}" rx="28" fill="none" style="stroke:var(--k-line)" stroke-opacity=".55"/>${daun(24, 6, 8, 1)}${daun(24, 6, 100, .9)}${bunga(20, 6, 17)}${bunga(37, 5, 12)}${bunga(9, 9, 12)}${daun(w - 24, 6, 172, 1)}${daun(w - 24, 6, 80, .9)}${bunga(w - 20, 6, 17)}${bunga(w - 37, 5, 12)}${bunga(w - 9, 9, 12)}`; };
    // Terowong: gerbang bunga di kedalaman sebenar. Kita berjalan perlahan sepanjang masa, dan lebih laju apabila kad turun
    const BIL = 9, JARAK = 270, PANJANG = BIL * JARAK, tr = $('terowong'); tr.innerHTML = ulang(BIL, (i) => `<img src="${g(`seksyen${i % 3 + 1}`)}" alt="">`);
    const gerbang = [...tr.children], lantai = $('lantai'), gz = lapis('gazebo'); let masaLalu = 0, melayang = 0;
    const kamera = ({ jalan, now, skrin, buka }) => {
      const beza = Math.min(.05, (now - masaLalu) / 1000 || 0); masaLalu = now; if (!calm && buka) melayang += beza * 15;
      const maju = melayang + skrin * 400;
      gerbang.forEach((e, i) => { let d = ((i * JARAK - maju) % PANJANG + PANJANG) % PANJANG - 215, s = 400 / (400 + d);
        e.style.transform = `scale(${s.toFixed(4)}) rotate(${(Math.sin(now / 2600 + i * 2) * .35).toFixed(3)}deg)`; e.style.zIndex = Math.round(3000 - d); e.style.opacity = (Math.min(1, (d + 215) / 70) * (1 - licin((d - 500) / 1500))).toFixed(3); });
      const q = lantai.offsetWidth / 520 || 1; lantai.style.transform = `rotateX(-90deg)`; lantai.style.backgroundPositionY = `${(-(maju % 400) * q).toFixed(1)}px`;
      gz.style.transform = `scale(${1 + .30 * Math.sin(jalan * Math.PI / 2)})`;
    };
    return { panel: hiasPanel, kamera };
};

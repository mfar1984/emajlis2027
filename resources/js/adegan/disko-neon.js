import ruang from '../ruang';

/** Disko Neon: lantai disko dengan bebola cermin. */
export default (alat) => {
    const { $, r, ulang } = alat;
    const panel = (w, h) => { const c = (m, k) => `x="${m}" y="${m}" width="${w - 2 * m}" height="${h - 2 * m}" rx="${k}" fill="none"`; return `<rect ${c(2, 26).replace('fill="none"', 'style="fill:var(--k-paper)" fill-opacity=".90"')}/><rect ${c(2, 26)} style="stroke:var(--k-line)" stroke-width="12" stroke-opacity=".16"/><rect ${c(2, 26)} style="stroke:var(--k-line)" stroke-width="6" stroke-opacity=".38"/><rect ${c(2, 26)} stroke="#ffd0ee" stroke-width="2"/><rect ${c(11, 19)} stroke="#27e6ff" stroke-width="5" stroke-opacity=".2"/><rect ${c(11, 19)} stroke="#a5f4ff" stroke-width="1.2"/>`; };
    $('bintik').innerHTML = ulang(44, (i) => `<i style="--x:${r(0, 97)}%;--y:${i % 2 ? r(70, 98) : r(2, 70)}%;--s:${r(3, 9)};--c:${['#ff7ab8', '#7fd0ff', '#fff2d8', '#b58cff'][i % 4]};--m:${r(4, 7)}s;--d:${-r(0, 7)}s"></i>`);
    return ruang(alat, panel, { debu: 0 });
};

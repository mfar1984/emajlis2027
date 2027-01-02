import ruang from '../ruang';

/** Malam Kristal: dewan makan malam dengan candelier. */
export default (alat) => {
    const { $, r, ulang } = alat;
    const panel = (w, h) => { const c = (m, k) => `M${m + 2 * k} ${m}H${w - m - 2 * k}v${k}h${k}v${k}h${k}V${h - m - 2 * k}h${-k}v${k}h${-k}v${k}H${m + 2 * k}v${-k}h${-k}v${-k}h${-k}V${m + 2 * k}h${k}v${-k}h${k}Z`; let k = ''; for (let i = -4; i < 5; i++) { const a = i * .19; k += `M${w / 2 + Math.sin(a) * 7} ${26 - Math.cos(a) * 7}L${w / 2 + Math.sin(a) * 25} ${26 - Math.cos(a) * 25}`; }
  return `<path d="${c(1, 9)}" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity=".93" stroke-width="1.8"/><path d="${c(8, 8)}" fill="none" style="stroke:var(--k-line)" stroke-opacity=".5"/><path d="M${w / 2 - 34} 1h68l-9 25h-50z" style="fill:var(--k-paper)"/><path d="${k}" stroke="#f3cd85" stroke-width="1.5"/>`; };
    $('gelembung').innerHTML = ulang(22, () => `<i style="--x:${r(3, 95)}%;--s:${r(4, 13)};--h:${r(-26, 26)};--m:${r(9, 18)}s;--d:${-r(0, 18)}s"></i>`);
    return ruang(alat, panel, { debu: 26 });
};

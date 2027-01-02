import ruang from '../ruang';

/** Taman Andalus: taman istana dengan kolam dan air pancut. */
export default (alat) => {
    const { bintangN } = alat;
    const panel = (w, h) => { const c = (m, k) => `M${m + k} ${m}H${w - m - k}L${w - m} ${m + k}V${h - m - k}L${w - m - k} ${h - m}H${m + k}L${m} ${h - m - k}V${m + k}Z`, b = (x, y, R) => `<path d="${bintangN(x, y, R, R * .765, 8)}" fill="#0f5a78" style="stroke:var(--k-line)" stroke-width="1.5"/><path d="${bintangN(x, y, R * .55, R * .42, 8)}" style="fill:var(--k-line)"/>`; return `<path d="${c(1, 22)}" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity=".95" stroke-width="1.8"/><path d="${c(8, 19)}" fill="none" style="stroke:var(--k-line)" stroke-opacity=".55"/>${b(w / 2, 2, 17)}${b(w / 2, h - 2, 12)}`; };
    return ruang(alat, panel);
};

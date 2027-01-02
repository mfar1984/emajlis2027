import ruang from '../ruang';

/** Merah Bahagia: halaman istana bertanglung di sebalik pintu bulat. */
export default (alat) => {
    const panel = (w, h) => { const c = (m, k) => `M${m + k} ${m}H${w - m - k}V${m + k / 2}H${w - m - k / 2}V${m + k}H${w - m}V${h - m - k}H${w - m - k / 2}V${h - m - k / 2}H${w - m - k}V${h - m}H${m + k}V${h - m - k / 2}H${m + k / 2}V${h - m - k}H${m}V${m + k}H${m + k / 2}V${m + k / 2}H${m + k}Z`; const s = (x, y, a) => `<path transform="translate(${x} ${y}) scale(${a})" d="M0 26V0H26V18H10V10H18" fill="none" style="stroke:var(--k-line)" stroke-width="2.4"/>`; return `<path d="${c(1, 22)}" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity="0.95" stroke-width="2"/><path d="${c(8, 20)}" fill="none" style="stroke:var(--k-line)" stroke-opacity=".5"/>${s(26, 26, '1 1')}${s(w - 26, 26, '-1 1')}${s(26, h - 26, '1 -1')}${s(w - 26, h - 26, '-1 -1')}`; };
    return ruang(alat, panel);
};

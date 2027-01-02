import ruang from '../ruang';

/** Emas Hitam: dewan gerbang emas dengan cincin yang berpusing. */
export default (alat) => {
    const panel = (w, h) => { const s = (x, y, a) => `<g transform="translate(${x} ${y}) scale(${a})" fill="none" style="stroke:var(--k-line)"><path d="M0 44V0H44" stroke-width="3"/><path d="M8 60V8H60" stroke-width="1"/><path d="M16 26L26 16" stroke-width="1.6"/></g>`; return `<path d="M1 1H${w - 1}V${h - 1}H1Z" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity="0.9" stroke-opacity=".55" stroke-width="1"/>${s(2, 2, '1 1')}${s(w - 2, 2, '-1 1')}${s(2, h - 2, '1 -1')}${s(w - 2, h - 2, '-1 -1')}`; };
    return ruang(alat, panel, { debu: 30 });
};

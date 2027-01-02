import ruang from '../ruang';

/** Kolam Cahaya: mandap yang bercahaya di hujung lorong kolam. */
export default (alat) => {
    const panel = (w, h) => { const c = (m, r) => `M${m} ${m + r}Q${m} ${m} ${m + r} ${m}H${w - m - r}Q${w - m} ${m} ${w - m} ${m + r}V${h - m - r}Q${w - m} ${h - m} ${w - m - r} ${h - m}H${m + r}Q${m} ${h - m} ${m} ${h - m - r}Z`, k = (x, y, a) => `<g transform="translate(${x} ${y}) rotate(${a})"><path d="M0 0C10 -14 30 -14 40 -3C28 4 12 6 0 0ZM0 0C-14 10 -14 30 -3 40C4 28 6 12 0 0ZM2 2C14 6 20 14 22 24C12 22 5 14 2 2Z" style="fill:var(--k-line)"/></g>`; return `<path d="${c(1, 34)}" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity="0.95" stroke-width="1.6"/><path d="${c(8, 28)}" fill="none" style="stroke:var(--k-line)" stroke-opacity=".5"/>${k(18, 18, 0)}${k(w - 18, 18, 90)}${k(w - 18, h - 18, 180)}${k(18, h - 18, 270)}`; };
    return ruang(alat, panel);
};

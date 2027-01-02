import ruang from '../ruang';

/** Teratai Pagi: tasik teratai berkabus dengan ikan koi. */
export default (alat) => {
    const { $, g, pentas } = alat;
    const panel = (w, h) => { const c = (m, r) => `M${m} ${m + r}Q${m} ${m} ${m + r} ${m}H${w - m - r}Q${w - m} ${m} ${w - m} ${m + r}V${h - m - r}Q${w - m} ${h - m} ${w - m - r} ${h - m}H${m + r}Q${m} ${h - m} ${m} ${h - m - r}Z`, k = (x, y, a) => `<g transform="translate(${x} ${y}) rotate(${a})"><path d="M0 0C10 -14 30 -14 40 -3C28 4 12 6 0 0ZM0 0C-14 10 -14 30 -3 40C4 28 6 12 0 0ZM2 2C14 6 20 14 22 24C12 22 5 14 2 2Z" style="fill:var(--k-line)"/></g>`; return `<path d="${c(1, 34)}" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity="0.94" stroke-width="1.6"/><path d="${c(8, 28)}" fill="none" style="stroke:var(--k-line)" stroke-opacity=".5"/>${k(18, 18, 0)}${k(w - 18, 18, 90)}${k(w - 18, h - 18, 180)}${k(18, h - 18, 270)}`; };
    const laluan = ['M-60 60C60 40 120 90 200 70S330 20 470 60', 'M470 110C360 140 300 80 210 110S60 150 -70 110', 'M-60 140C80 170 150 110 240 135S380 170 480 130'];
    $('ikan').innerHTML = [[58, 24, 0, 1], [70, 30, -12, 2], [64, 27, -20, 1]].map(([s, m, d, n]) => `<i style="--s:${s};--m:${m}s;--d:${d}s;--g:url('${g(`koi${n}`)}')"><b></b></i>`).join('');
    // offset-path hanya menerima piksel, jadi laluan ikan dikira semula apabila saiz pentas berubah
    const saiz = new ResizeObserver(() => { const q = pentas.offsetWidth / 400; [...$('ikan').children].forEach((e, i) => { e.style.offsetPath = `path('${laluan[i].replace(/-?\d+/g, (x) => Math.round(x * q))}')`; }); });
    saiz.observe(pentas);
    return { ...ruang(alat, panel), buang: () => saiz.disconnect() };
};

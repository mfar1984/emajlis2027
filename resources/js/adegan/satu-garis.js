import ruang from '../ruang';

/** Satu Garis: lorong lengkung dan dawai emas. */
export default (alat) => {
    const panel = (w, h) => { const g = (m, R) => `M${m} ${h - m}V${m + R}A${(w - 2 * m) / 2} ${R} 0 0 1 ${w - m} ${m + R}V${h - m}Z`; return `<rect x="1" y="1" width="${w - 2}" height="${h - 2}" rx="26" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity="0.93" stroke-width="1.3"/><path d="M${w / 2 - 46} 1H${w / 2 + 46}" style="stroke:var(--k-paper)" stroke-width="5"/><path d="M${w / 2 - 38} 0C${w / 2 - 22} -7 ${w / 2 - 10} -5 ${w / 2} 0C${w / 2 + 10} 5 ${w / 2 + 22} 7 ${w / 2 + 38} 0" fill="none" style="stroke:var(--k-line)" stroke-width="2"/><circle cx="${w / 2}" cy="0" r="3.4" style="fill:var(--k-line)"/>`; };
    return ruang(alat, panel);
};

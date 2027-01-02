import ruang from '../ruang';

/** Belon Pesta: taman belon dan kek hari jadi. */
export default (alat) => {
    const { $, r, ulang, g } = alat;
    const panel = (w, h) => { const n = Math.round(w / 26), s = w / n; let b = ''; const W = ['#e8a02f', '#f08a78', '#1f9aa0', '#ff6655', '#f3c25f']; for (let i = 0; i < n; i++) b += `<path d="M${i * s + 3} 0h${s - 6}l${3 - s / 2} 19z" transform="translate(0 ${(12 + 10 * Math.sin((i + .5) / n * Math.PI)).toFixed(1)})" fill="${W[i % 5]}"/>`;
  return `<rect x="1" y="1" width="${w - 2}" height="${h - 2}" rx="26" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity=".95" stroke-width="2"/><path d="M8 12Q${w / 2} 32 ${w - 8} 12" fill="none" stroke="#c9822a" stroke-width="1.4"/><g>${b}</g>`; };
    $('letup').innerHTML = ulang(46, (i) => { const a = r(0, 6.28), d = r(60, 330); return `<i style="--x:${Math.cos(a) * d * .7};--y:${Math.sin(a) * d - 110};--s:${r(8, 17)};--d:${r(.5, .9)}s;--g:url('${g(`kl${i % 4 + 1}`)}')"><b></b></i>`; });
    return ruang(alat, panel, { debu: 0 });
};

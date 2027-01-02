/**
 * Gerakan yang dikongsi oleh adegan berlapis: setiap .dekat berada pada jarak data-d di hadapan kamera, dan kamera berjalan melaluinya.
 * Gayanya di bawah .ruang dalam app.css. Pilihan: debu (bilangan), hayun (ayunan kamera), undur (jarak sebelum kad dibuka), jauh (sejauh mana kamera berjalan).
 */
export default ({ pentas, $, g, r, ulang, licin, lapis, calm, keadaan }, panel, { debu = 18, hayun = .17, undur = .9, jauh = 4.6 } = {}) => {
    $('debu').innerHTML = ulang(debu, () => `<i style="--x:${r(4, 92)}%;--y:${r(18, 94)}%;--s:${r(2, 6)};--m:${r(5, 10)}s;--d:${-r(0, 12)}s"><img src="${g('debu')}" alt=""></i>`);
    pentas.querySelectorAll('.gugur').forEach((e) => {
        const [kecil, besar] = e.dataset.s.split(',').map(Number), gambar = e.dataset.g.split(',').map(g), masa = Number(e.dataset.m);
        e.innerHTML = ulang(Number(e.dataset.n), (i) => `<i style="--x:${r(-20, 400)};--s:${r(kecil, besar)};--h:${r(-60, 60)};--m:${r(masa, masa * 1.8)}s;--d:${-r(0, 24)}s"><b style="--k:${r(1.6, 3.4)}s;background-image:url('${gambar[i % gambar.length]}')"></b></i>`);
    });

    const langit = lapis('langit');
    const dekat = [...pentas.querySelectorAll('.dekat')].map((e) => ({ e, d: Number(e.dataset.d), pudar: 'pudar' in e.dataset }));
    /** Helaian gambar: n bingkai dalam k lajur. */
    const helaian = (e) => { const n = Number(e.dataset.n), k = Number(e.dataset.kol ?? e.dataset.k); return { e, n, k, baris: Math.ceil(n / k), kini: -1 }; };
    const papar = (o, i) => {
        if (i === o.kini) return;
        o.kini = i;
        o.e.style.backgroundPosition = `${o.k > 1 ? i % o.k / (o.k - 1) * 100 : 0}% ${o.baris > 1 ? Math.floor(i / o.k) / (o.baris - 1) * 100 : 0}%`;
    };
    const filem = [...pentas.querySelectorAll('.filem')].map((e) => ({ ...helaian(e), laju: Number(e.dataset.fps), lapis: e.closest('.dekat') }));
    const mekar = $('mekar') && helaian($('mekar'));
    let lalu = 0, masuk = 0, bunga = 0;

    const kamera = ({ masuk: m, jalan, now }) => {
        // Kamera masuk ketika kad dibuka, beralih perlahan setiap masa, dan berjalan ke hadapan apabila kad turun.
        const gone = Math.min(.05, (now - lalu) / 1000);
        lalu = now;
        masuk = keadaan(masuk, gone, 4.7);
        const buka = licin(masuk), maju = jauh * m * (.3 + .7 * Math.sin(jalan * Math.PI)) - undur * (1 - buka);
        const cx = calm ? 0 : hayun * Math.sin(now / 4300) * buka, cy = calm ? 0 : .05 * Math.sin(now / 3100);

        dekat.forEach(({ e, d, pudar }) => {
            const jarak = d - maju, jelas = licin((jarak - 1.5) / 1.3) * (pudar ? 1 - licin(m * 1.9 - .15) : 1);
            e.style.transform = `translate3d(calc(${(-529 * cx / Math.max(jarak, 1)).toFixed(2)} * var(--q)), calc(${(529 * cy / Math.max(jarak, 1)).toFixed(2)} * var(--q)), 0) scale(${(d / Math.max(jarak, .9)).toFixed(4)})`;
            e.style.opacity = jelas.toFixed(3);
            e.style.visibility = jelas < .01 ? 'hidden' : '';
        });
        if (langit) langit.style.transform = `translate(${(-cx * 2).toFixed(2)}%, ${-jalan * 3}%) scale(${1 + .05 * m})`;
        if (! calm) filem.forEach((o) => o.lapis.style.visibility || papar(o, Math.floor(now / 1000 * o.laju) % o.n));
        if (mekar) {
            bunga = keadaan(bunga, gone, 2.2);
            papar(mekar, Math.min(mekar.n - 1, Math.floor(bunga * mekar.n)));
        }
    };

    return { panel, kamera };
};

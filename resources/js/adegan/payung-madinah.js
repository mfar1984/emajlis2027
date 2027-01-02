/** Payung Madinah: payung besar di dataran masjid mekar dari subuh ke pagi. */
export default ({ pentas, $, g, r, ulang, licin, lapis, bintangN, calm, keadaan }) => {
    $('burung').innerHTML = ulang(7, () => `<i style="--y:${r(90, 330)};--s:${r(18, 42)};--m:${r(17, 30)}s;--d:${-r(0, 30)}s;--k:${r(.55, .8)}s"><b></b></i>`);
    $('lepas').innerHTML = [[-250, -330, 80, -1], [230, -380, 92, 1], [-120, -470, 70, -1], [150, -500, 64, 1], [300, -190, 74, 1], [-310, -150, 66, -1]].map(([x, y, s, c], i) => `<i style="--x:${x};--y:${y};--s:${s};--c:${c};--d:${1.7 + i * .24}s;--k:${.42 + i * .03}s"><b></b></i>`).join('');
    $('debu').innerHTML = ulang(24, () => `<i style="--x:${r(4, 90)}%;--y:${r(20, 92)}%;--s:${r(2, 6)};--m:${r(5, 10)}s;--d:${-r(0, 12)}s"><img src="${g('debu')}" alt=""></i>`);
    const panel = (w, h) => { const ark = (m, t) => { const a = 74 - t; return `M${m} ${h - m - 18}V${a}C${m} ${a - 26} ${m + 12} ${a - 30} ${m + 24} ${a - 32}C${w * .28} ${a - 40} ${w * .42} ${a - 52} ${w / 2} ${m - 20 + t * .2}C${w * .58} ${a - 52} ${w * .72} ${a - 40} ${w - m - 24} ${a - 32}C${w - m - 12} ${a - 30} ${w - m} ${a - 26} ${w - m} ${a}V${h - m - 18}Q${w - m} ${h - m} ${w - m - 18} ${h - m}H${m + 18}Q${m} ${h - m} ${m} ${h - m - 18}Z`; }; return `<path d="${ark(1, 30)}" style="fill:var(--k-paper);stroke:var(--k-line)" fill-opacity=".96" stroke-width="2"/><path d="${ark(9, 22)}" fill="none" stroke="#0b6146" stroke-opacity=".55" stroke-width="1.2"/><path d="${bintangN(w / 2, -16, 17, 12.5, 8)}" fill="#0b6146" stroke="#d2a24c" stroke-width="2"/><path d="${bintangN(w / 2, -16, 7, 5, 8)}" fill="#f0cd84"/>${[[24, h - 24], [w - 24, h - 24]].map(([x, y]) => `<path d="${bintangN(x, y, 8, 5.6, 8)}" style="fill:var(--k-line)"/>`).join('')}`; };

    // Payung mekar: siri gambar dari subuh ke pagi, bercampur supaya gerakannya licin. Selepas itu lapisan berasingan mengambil alih.
    const kanvas = $('siri').querySelector('canvas'), pena = kanvas.getContext('2d'), siri = [...$('siri').querySelectorAll('img')], masa = siri.map((i) => Number(i.dataset.t));
    let lukisan = -1, lalu = 0, buka = 0;
    const lukis = (p) => {
        if (p === lukisan) return;
        let i = 0;
        while (i < siri.length - 2 && masa[i + 1] <= p) i++;
        const a = siri[i], b = siri[i + 1], campur = licin(((p - masa[i]) / (masa[i + 1] - masa[i]) - .25) / .5);
        if (! a.complete || ! a.naturalWidth) return;
        pena.clearRect(0, 0, 600, 1110);
        pena.globalCompositeOperation = 'lighter';
        pena.globalAlpha = b.naturalWidth ? 1 - campur : 1;
        pena.drawImage(a, 0, 0, 600, 1110);
        if (campur && b.naturalWidth) { pena.globalAlpha = campur; pena.drawImage(b, 0, 0, 600, 1110); }
        lukisan = p;
    };
    const sedia = setTimeout(() => siri.forEach((i) => i.decode().catch(() => {})), 60);

    const dekat = [...pentas.querySelectorAll('.dekat')].map((e) => ({ e, d: Number(e.dataset.d) }));
    const L = Object.fromEntries(['langit', 'awan', 'bingkai'].map((n) => [n, lapis(n)]));
    const kamera = ({ masuk: m, jalan, now }) => {
        const gone = Math.min(.05, (now - lalu) / 1000), s = Math.sin(jalan * Math.PI), maju = 1.5 * m + 3.6 * m * s;
        lalu = now;
        buka = keadaan(buka, gone, 5.4);
        const mekar = Math.max(0, (buka * 5.4 - 1.5) / 3.9);
        if (mekar < 1) lukis(mekar);
        pentas.classList.toggle('siap', mekar >= 1);
        L.bingkai.style.transform = `scale(${1 + 1.5 * m})`;
        L.bingkai.style.opacity = 1 - licin((m - .55) / .4);
        L.bingkai.style.visibility = m > .96 ? 'hidden' : '';
        dekat.forEach(({ e, d }, i) => {
            const jarak = d - maju, jelas = licin((jarak - 1.6) / 1.4);
            e.style.transform = `scale(${d / Math.max(jarak, .9)}) translateY(${calm ? 0 : .10 * Math.sin(now / 1500 + i * .9) * (d < 34 && i > 1 ? 1 : 0)}%)`;
            e.style.opacity = jelas;
            e.style.visibility = jelas < .01 ? 'hidden' : '';
        });
        L.langit.style.transform = `translateY(${-jalan * 3}%) scale(${1 + .06 * m})`;
        L.awan.style.transform = `scale(${1 + .15 * m * s})`;
    };
    return { panel, kamera, alas: true, buang: () => clearTimeout(sedia) };
};

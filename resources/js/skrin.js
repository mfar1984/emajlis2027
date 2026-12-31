import { calm } from './motion';
import cabutan from './skrin/cabutan';
import styles from './skrin/gaya';
import { bar, panel } from './skrin/tetapan';

/*
 | Skrin dewan. Gambar baharu memintas yang sedang dipaparkan, kemudian semua gambar dan ucapan bersambung mengikut giliran.
 | Rupanya dilukis oleh skrin/gaya.js. Tetapan disimpan dalam pelayar komputer dewan sahaja.
 */
const ASK = 4000; // Jarak antara pertanyaan kepada pelayan
const AHEAD = 12; // Item yang disediakan, supaya jalur kecil pada gaya songket penuh
const WISH = 4; // Satu ucapan selepas setiap beberapa gambar
const CHEER = 20; // Saat ucapan selepas kiraan detik tamat
const YIELD = 2000; // Yang dipintas oleh gambar baharu kekal sekurang-kurangnya selama ini, supaya peralihannya selesai

const $ = (id) => document.getElementById(id);
const body = document.body;
const setup = JSON.parse($('tetapan')?.textContent ?? 'null');

/** Senarai yang berputar: yang baru tiba dahulu, kemudian yang paling lama tidak kelihatan. */
const turns = () => {
    const last = new Map();
    let items = [];
    let ids = new Set();
    let turn = 0;
    let begun = false;
    return {
        set(next) {
            // Yang sudah ada semasa skrin dibuka mengambil giliran biasa. Hanya yang tiba selepas itu memotong barisan.
            if (! begun) next.forEach((item, at) => last.set(item.id, at - next.length));
            begun = true;
            items = next;
            ids = new Set(next.map((item) => item.id));
            [...last.keys()].forEach((id) => ids.has(id) || last.delete(id));
        },
        /** Gagal dimuatkan: ambil giliran biasa yang pertama. */
        retry(id) { last.set(id, -1e9); },
        has: (id) => ids.has(id),
        size: () => items.length,
        some: (n) => items.slice(0, n),
        /** Yang belum pernah kelihatan, mengikut turutan ia dihantar. Senarai bermula dengan yang terbaharu. */
        fresh() {
            const item = items.findLast((each) => ! last.has(each.id));
            if (item) last.set(item.id, ++turn);
            return item;
        },
        next(skip) {
            const item = items.filter((each) => ! skip.has(each.id)).sort((a, b) => (last.get(a.id) ?? 0) - (last.get(b.id) ?? 0))[0];
            if (item) last.set(item.id, ++turn);
            return item;
        },
    };
};

const start = () => {
    /* ---------- Tetapan ---------- */
    const plain = () => ({ style: null, base: null, lang: setup.lang, bg: { album: 'cerah', taman: 'cerah' }, song: null, loud: false, vol: 60, secs: 7, cap: true, wish: true, move: ! calm(), qr: true, size: 4, line: '', at: null, logo: '' });
    let S = plain();
    try { S = { ...S, ...JSON.parse(setup.key && localStorage.getItem(setup.key) || '{}') }; } catch { /* Storan ditutup: tetapan asal digunakan. */ }
    const save = () => { try { if (setup.key) localStorage.setItem(setup.key, JSON.stringify(S)); } catch { /* Sama seperti di atas. */ } };
    const t = (key) => setup.text[S.lang]?.[key] ?? setup.text[setup.lang][key];
    const many = (key, n) => { const forms = t(key).split('|'); return (n === 1 ? forms[0] : forms.at(-1)).replace(':n', n); };

    let server = setup.items.style;
    // Gaya yang dipilih di skrin ini kekal sehingga tuan rumah memilih gaya lain dari dashboard.
    const style = () => S.style && S.base === server ? S.style : server;
    let decor = setup.items.decor;
    // Latar tuan rumah menentukan sama ada tulisan dan hiasan gaya itu cerah atau gelap.
    const bg = () => decor.back ? (decor.light ? 'cerah' : 'gelap') : S.bg[style()] === 'kad' && ! setup.design ? 'gelap' : S.bg[style()] ?? 'gelap';
    const looks = styles($('pentas'), { cap: () => S.cap, say: () => S.wish, move: () => S.move, moment: () => body.dataset.detik, t, name: setup.name });
    let look = looks[style()];

    /* ---------- Barisan gambar dan ucapan ---------- */
    let photos = turns();
    let wishes = turns();
    let count = setup.items.count, shut = Boolean(setup.items.closed);
    let version = setup.version;
    let queue = []; // Yang sedang dipaparkan dahulu, kemudian yang akan datang
    let past = [];
    let used = 0;
    let since = 0; // Gambar sejak ucapan terakhir
    let playing = true;
    let sample = false;
    let real = setup.items;
    let shownAt = 0;
    let timer;
    let run = 0; // Bertambah apabila barisan dimulakan semula, supaya muat turun yang lama diabaikan
    const known = new Map(); // Nisbah setiap gambar yang sudah dimuatkan
    const ready = new Set(); // Gambar penuh yang sudah ada dalam pelayar
    const empty = () => ! queue.some((item) => ! item.wish);

    const fetchImage = async (url) => {
        const image = new Image();
        image.src = url;
        try { await image.decode(); } catch { return null; }
        return image;
    };
    const address = (item) => item.url ? item : { ...item, url: setup.photo.replace(':id', item.id), small: `${setup.photo.replace(':id', item.id)}?small=1` };
    const measure = async (item) => {
        if (! known.has(item.id)) {
            const image = await fetchImage(item.small);
            if (! image) return false;
            known.set(item.id, image.naturalWidth / image.naturalHeight);
        }
        item.r = known.get(item.id);
        return true;
    };
    const whole = async (item) => {
        if (item.wish || ready.has(item.id)) return true;
        const ok = !! await fetchImage(item.url);
        if (ok) ready.add(item.id);
        return ok;
    };
    const wishOf = (item) => item && { id: item.id, wish: item.text, name: item.name };
    const alive = (item) => item.wish ? S.wish && wishes.has(item.id) : photos.has(item.id);

    const draw = () => {
        const waiting = new Set(queue.map((item) => item.id));
        const wish = () => S.wish ? wishOf(wishes.next(waiting)) : null;
        if (since >= WISH) {
            since = 0;
            const item = wish();
            if (item) return item;
        }
        const photo = photos.next(waiting);
        since++;
        return photo ? { ...address(photo) } : wish();
    };
    /** Sediakan barisan. Gambar yang gagal dimuatkan dilangkau, dan dicuba semula pada giliran seterusnya. */
    let filling = null;
    const fill = () => filling ??= (async () => {
        const mine = run;
        for (let bad = 0; queue.length < AHEAD && bad < 6;) {
            const item = draw();
            if (! item) break;
            const ok = item.wish || await measure(item);
            if (mine !== run) break;
            if (! ok) bad++;
            else if (alive(item)) queue.push(item);
        }
    })().finally(() => { filling = null; });

    /* ---------- Tayangan ---------- */
    const total = () => photos.size() + (S.wish ? wishes.size() : 0);
    const dwell = () => {
        const waiting = queue.slice(used).filter((item) => item.fresh).length;
        const base = S.secs * 1000 * (style() === 'album' ? 1.4 : 1); // Album memuatkan lebih banyak gambar sekali gus
        // Semakin panjang barisan gambar baharu, semakin cepat ia bergerak, supaya setiap tetamu segera nampak gambarnya.
        // Ucapan pada gambar masih perlu sempat dibaca.
        const read = S.wish && queue.slice(0, used).some((item) => item.words) ? 5000 : 0;
        if (waiting) return Math.max(read, Math.min(base, waiting > 10 ? 3000 : waiting > 3 ? 4000 : 5000));
        const words = Math.max(0, ...queue.slice(0, used).map((item) => item.wish || (S.wish && item.words) ? 3000 + (item.wish ?? item.words).length * 45 : 0));
        return Math.max(words, queue.slice(0, used).some((item) => item.fresh) ? base * 1.5 : base);
    };
    let held = false; // Cabutan bertuah memenuhi skrin, dan gambar baharu menunggu di belakangnya
    let due = 0; // Bila yang sedang dipaparkan patut bertukar
    const plan = (ms = dwell(), cut = false) => {
        clearTimeout(timer);
        due = Date.now() + ms;
        if (playing && ! held && ! empty()) timer = setTimeout(() => step(false, cut), ms);
    };
    /** Gambar kecil di sekeliling gambar utama tidak menunggu giliran, supaya dinding dan tali terus penuh. */
    const adorn = async () => {
        const [mine, on] = [run, look];
        if (! on.slots) return;
        const list = [];
        for (const each of photos.some(on.slots * 2)) {
            const item = { ...address(each) };
            if (! await measure(item)) continue;
            if (mine !== run || on !== look || body.hasAttribute('data-empty')) return;
            if (! alive(item)) continue;
            list.push(item);
            if (on.room()) on.hang(item);
        }
        on.repeat?.(list.filter(alive));
    };
    const present = (back = false) => {
        const was = body.hasAttribute('data-empty');
        body.toggleAttribute('data-empty', empty());
        if (empty()) {
            clearTimeout(timer);
            $('pentas').replaceChildren();
            used = 0;
            if (! was) tools();
            return;
        }
        if (was) {
            look.open([...queue, ...past.flat()]);
            adorn();
            tools();
        }
        // Masa jalur kecil diketahui selepas gaya memberitahu berapa item yang digunakan.
        used = look.show(queue, back);
        body.style.setProperty('--lama', `${dwell()}ms`);
        shownAt = Date.now();
        plan();
    };
    const redraw = () => {
        if (empty()) return present();
        look.open([...queue, ...past.flat()]);
        adorn();
        present();
    };

    let stepping = false;
    /**
     * Ke hadapan atau ke belakang. Gambar penuh dimuatkan dahulu, jadi tiada petak kosong pada projektor.
     * Yang dipintas (cut) kembali selepas semua gambar baharu, sekali sahaja, supaya tayangan tidak berulang apabila gambar masuk bertalu-talu.
     */
    const step = async (back = false, cut = false) => {
        if (stepping) return;
        stepping = true;
        const mine = run;
        try {
            if (back) {
                const before = past.pop();
                if (! before) return plan();
                queue.unshift(...before.filter(alive).map((item) => ({ ...item, cut: true })));
            } else {
                await fill();
                if (mine !== run) return;
                if (total() <= used && ! queue.slice(used).length) return plan();
                const out = queue.splice(0, used).map((item) => ({ ...item, fresh: false }));
                const again = cut ? out.filter((item) => ! item.cut) : [];
                const done = out.filter((item) => ! again.includes(item));
                if (done.length) past.push(done);
                queue.splice(queue.findLastIndex((each) => each.fresh) + 1, 0, ...again.map((item) => ({ ...item, cut: true })));
                past = past.slice(-20);
                used = 0;
                await fill();
            }
            const need = style() === 'album' ? 4 : 1;
            for (let tries = 0; tries < 12; tries++) {
                const next = queue.slice(0, need);
                const ok = await Promise.all(next.map(whole));
                if (mine !== run) return;
                // Gambar baharu mungkin tiba di hadapan barisan semasa menunggu, dan ia juga mesti dimuatkan dahulu.
                if (ok.every(Boolean) && next.every((each, i) => each === queue[i])) break;
                queue = queue.filter((item) => ! next.some((each, i) => each === item && ! ok[i]));
            }
            // Talian terputus: gambar terakhir yang berjaya dimuatkan kekal di skrin.
            if (empty() && past.length && total()) queue.unshift(...past.pop().filter((item) => alive(item) && (item.wish || ready.has(item.id))));
            queue = queue.filter(alive);
            present(back);
            queue.slice(used, used + need).forEach(whole);
        } finally {
            stepping = false;
        }
        if (! empty() && queue.slice(used).some((item) => item.fresh)) yieldNow();
    };

    /** Beri laluan kepada gambar baharu. Gambar baharu yang lain tidak dipintas, cuma dipercepat. */
    const yieldNow = () => {
        if (! playing || held || stepping) return;
        const [left, shown] = [due - Date.now(), Date.now() - shownAt];
        if (queue.slice(0, used).some((item) => item.fresh)) {
            if (dwell() - shown < left) plan(Math.max(0, dwell() - shown));
            return;
        }
        const soon = Math.max(0, YIELD - shown);
        if (left > soon) plan(soon, left - soon > 1500);
    };

    /** Gambar yang baru tiba dimasukkan di hadapan barisan, mengikut turutan ia dihantar. */
    const welcome = async () => {
        const mine = run;
        let some = false;
        for (let item; (item = photos.fresh());) {
            const next = { ...address(item), fresh: true };
            const ok = await measure(next);
            if (mine !== run) return;
            if (! alive(next)) continue;
            if (! ok) { photos.retry(item.id); continue; }
            queue.splice(Math.max(used, queue.findLastIndex((each) => each.fresh) + 1), 0, next);
            some = true;
            if (body.hasAttribute('data-empty')) await step();
            else { whole(next); yieldNow(); }
        }
        for (let item; (item = wishes.fresh());) if (S.wish) queue.splice(Math.min(queue.length, Math.max(used + 2, queue.findLastIndex((each) => each.fresh) + 1)), 0, wishOf(item));
        if (some && ! body.hasAttribute('data-empty') && style() === 'songket') look.strip(queue);
    };

    const take = (items) => {
        count = items.count;
        shut = Boolean(items.closed);
        photos.set(items.photos);
        wishes.set(items.wishes);
        // Yang disorok atau dipadam hilang serta-merta, tanpa menunggu giliran.
        const gone = queue.slice(0, used).some((item) => ! alive(item));
        used = queue.slice(0, used).filter(alive).length;
        queue = queue.filter(alive);
        past = past.map((each) => each.filter(alive)).filter((each) => each.length);
        if (! body.hasAttribute('data-empty')) look.drop((id) => photos.has(id));
        if (gone) {
            // Gambar lama mesti hilang sekarang, jadi latar dilukis semula tanpa peralihan.
            used = 0;
            fill().then(async () => {
                await Promise.all(queue.slice(0, 4).map(whole));
                redraw();
            });
            if (empty()) present();
        }
        speak();
        words();
        welcome();
    };

    /** Mulakan semula dengan senarai lain: gambar contoh, atau gambar sebenar. */
    const begin = async (items) => {
        run++;
        const mine = run;
        clearTimeout(timer);
        await filling;
        if (mine !== run) return;
        [photos, wishes, queue, past, used, since] = [turns(), turns(), [], [], 0, 0];
        count = items.count;
        shut = Boolean(items.closed);
        photos.set(items.photos);
        wishes.set(items.wishes);
        speak();
        words();
        await fill();
        if (mine !== run) return;
        await Promise.all(queue.slice(0, 4).map(whole));
        if (mine !== run) return;
        queue = queue.filter((item) => item.wish || ready.has(item.id) || queue.indexOf(item) > 3);
        body.setAttribute('data-empty', '');
        present();
        tools();
    };
    const demo = (on) => {
        if (on === sample) return;
        sample = on;
        begin(on ? { photos: setup.samples, wishes: [], count: [setup.samples.length, setup.samples.length] } : real);
        $('contoh').hidden = ! on;
        $('contoh').innerHTML = '<span></span><button type="button" data-do="sample"></button>';
        words();
        if (! $('set').hidden) draws();
    };

    /* ---------- Cabutan bertuah ---------- */
    const drift = setup.now - Date.now();
    const lucky = cabutan($('cabut'), { t, move: () => S.move, now: () => Date.now() + drift, address, photos: () => real.photos, load: fetchImage });
    const lot = () => {
        const was = held;
        held = lucky.set(real.draw);
        body.toggleAttribute('data-cabut', held);
        if (held) clearTimeout(timer);
        else if (was) plan(1500);
    };

    /* ---------- Sebelum gambar pertama: ucapan di bawah kod QR ---------- */
    const wish = $('ucapan');
    let spoken = null;
    let turning;
    const speak = () => {
        clearTimeout(turning);
        const on = S.wish && body.hasAttribute('data-empty');
        const next = on ? wishes.next(new Set([spoken?.id])) ?? (spoken && wishes.has(spoken.id) ? spoken : null) : null;
        if (next?.id !== spoken?.id) {
            wish.hidden = ! next;
            if (next) {
                const [text, name] = wish.children;
                text.textContent = next.text;
                name.textContent = next.name;
                wish.dataset.size = next.text.length > 260 ? 's' : next.text.length > 110 ? 'm' : 'l';
                squeeze();
                if (S.move) wish.animate([{ opacity: 0, translate: '0 2vh' }, { opacity: 1, translate: '0 0' }], { duration: 700, easing: 'ease-out' });
            }
        }
        spoken = next;
        if (next) turning = setTimeout(speak, 7000 + next.text.length * 45);
    };
    /** Ucapan panjang dikecilkan sehingga muat, kerana tiada siapa boleh menatal skrin dewan. */
    const squeeze = () => {
        const text = wish.firstElementChild;
        text.style.fontSize = '';
        for (let size = parseFloat(getComputedStyle(text).fontSize); size > 12 && text.scrollHeight > text.clientHeight + 1; size *= .94) text.style.fontSize = `${size}px`;
    };

    /* ---------- Muzik ---------- */
    const audio = new Audio();
    audio.loop = true;
    let own = null; // { name, url } lagu daripada komputer ini
    let trouble = false;
    const song = () => {
        const id = S.song ?? String(setup.song ?? '');
        return id === 'own' ? (own ? 'own' : '') : setup.songs.some((each) => String(each.id) === id) ? id : '';
    };
    const sing = async () => {
        const id = song();
        const url = id === 'own' ? own.url : setup.songs.find((each) => String(each.id) === id)?.url;
        audio.volume = S.vol / 100;
        if (! S.loud || ! url) return void audio.pause();
        if (audio.dataset.url !== url) {
            audio.src = url;
            audio.dataset.url = url;
        }
        try {
            await audio.play();
            trouble = false;
        } catch (error) {
            // Pelayar tidak membenarkan bunyi sebelum sesiapa menekan sesuatu. Selepas itu, ketikan pertama menghidupkannya.
            if (error.name === 'NotSupportedError') trouble = true;
            if (error.name === 'NotAllowedError') document.addEventListener('pointerdown', sing, { once: true });
        }
        tools();
    };

    /* ---------- Rupa dan kawalan ---------- */
    const words = () => {
        document.documentElement.lang = setup.tags[S.lang] ?? S.lang;
        document.querySelectorAll('[data-t]').forEach((el) => { el.textContent = t(el.dataset.t); });
        $('kira').textContent = count[0] ? [many('photos', count[0]), ...count[1] ? [many('guests', count[1])] : []].join(S.lang === 'zh' ? '，' : ', ') : '';
        const qr = $('kod');
        qr.querySelector('b').textContent = S.line || t('scan');
        qr.hidden = ! S.qr || shut;
        qr.style.setProperty('--size', S.size);
        qr.style.inset = S.at ? `${S.at.y}% auto auto ${S.at.x}%` : '';
        $('logo').hidden = ! S.logo;
        $('nama').hidden = ! S.logo && ! (decor.text.on && (decor.text.kind || decor.text.name || decor.text.count));
        if (S.logo) $('logo').src = S.logo;
        if (sample) {
            const [label, button] = $('contoh').children;
            label.textContent = t('sample');
            button.textContent = t('sample.off');
        }
    };
    const framed = window !== top; // Contoh kecil dalam dashboard tidak memerlukan kawalan
    const tools = () => {
        $('bar').hidden = framed;
        const at = document.activeElement?.closest?.('#bar [data-do]')?.dataset.do;
        $('bar').innerHTML = bar(t, { empty: empty(), playing, loud: S.loud && !! song() && ! audio.paused, full: !! document.fullscreenElement, canFull: document.fullscreenEnabled });
        if (at) $('bar').querySelector(`[data-do="${at}"]`)?.focus({ preventScroll: true });
    };
    const draws = () => {
        const box = $('set');
        const scroll = box.querySelector('.sk-isi')?.scrollTop ?? 0;
        box.setAttribute('aria-label', t('set'));
        box.innerHTML = panel(t, { S, setup, style: style(), bg: bg(), song: song(), own: own?.name, decked: !! decor.back, empty: empty(), sample });
        if (trouble) {
            const note = document.createElement('small');
            note.setAttribute('role', 'alert');
            note.textContent = t('song.error');
            box.querySelector('#s-song').after(note);
        }
        box.querySelector('.sk-isi').scrollTop = scroll;
    };
    /** Latar dan logo yang disusun oleh tuan rumah di dashboard. */
    const file = (id) => setup.file.replace(':id', id);
    const deck = () => {
        const { text } = decor;
        const name = $('nama');
        const placed = text.x !== null;
        name.classList.toggle('sk-letak', placed);
        name.dataset.sisi = text.x < 30 ? 'kiri' : text.x > 70 ? 'kanan' : 'tengah';
        name.style.cssText = placed ? `left:${text.x}%;top:${text.y}%;translate:-${text.x}% -${text.y}%;--besar:${text.size / 100}` : `--besar:${text.size / 100}`;
        name.querySelector('[data-t=kind]').hidden = ! text.on || ! text.kind;
        name.querySelector('h2').hidden = ! text.on || ! text.name;
        $('kira').hidden = ! text.on || ! text.count;
        const shade = `rgb(0 0 0 / ${decor.fade / 100})`;
        body.toggleAttribute('data-latar', !! decor.back);
        body.style.setProperty('--latar', decor.back === 'photo' ? `linear-gradient(${shade}, ${shade}), url("${file(decor.file)}") 50% / cover no-repeat, #555` : decor.back ? decor.colour : '');
        $('latar').hidden = ! decor.back;
        document.querySelectorAll('[data-logo]').forEach((box) => {
            box.hidden = ! decor.logos.length;
            // Gambar yang sama dikekalkan, supaya ia tidak berkelip apabila logo dialihkan.
            const had = new Map([...box.children].map((el) => [el.dataset.id, el]));
            box.replaceChildren(...decor.logos.map((logo) => {
                const el = had.get(logo.id) ?? Object.assign(document.createElement('img'), { src: file(logo.id), alt: '' });
                el.dataset.id = logo.id;
                el.classList.toggle('sk-alas', logo.plate);
                el.style.cssText = `left:${logo.x}%;top:${logo.y}%;translate:-${logo.x}% -${logo.y}%;--saiz:${logo.size}`;
                return el;
            }));
        });
    };
    /** Beritahu penyunting di mana tulisan acara berada, dalam peratus skrin, supaya pemegangnya tepat. */
    const tell = () => {
        if (! framed) return;
        const { left, top, width, height } = $('nama').getBoundingClientRect();
        parent.postMessage({ nama: { left: left / innerWidth, top: top / innerHeight, width: width / innerWidth, height: height / innerHeight } }, location.origin);
    };
    let decks = 0;
    const redeck = async (next) => {
        if (! next || JSON.stringify(next) === JSON.stringify(decor)) return;
        const mine = ++decks;
        // Gambar latar dimuatkan dahulu, supaya skrin tidak kosong seketika.
        if (next.back === 'photo' && (decor.back !== 'photo' || next.file !== decor.file)) await fetchImage(file(next.file));
        if (mine !== decks) return;
        const was = [decor.back, decor.light].join();
        decor = next;
        deck();
        if (was !== [decor.back, decor.light].join()) paint();
        else words();
        tell();
    };
    const paint = () => {
        body.dataset.style = style();
        body.dataset.bg = bg();
        body.classList.toggle('sk-tenang', ! S.move);
        body.classList.toggle('sk-henti', ! playing);
        words();
        tools();
        if (! $('set').hidden) draws();
        save();
    };
    const restyle = () => {
        look = looks[style()];
        paint();
        if (! empty()) redraw();
    };

    const acts = {
        prev: () => step(true),
        next: () => step(),
        play() { playing = ! playing; paint(); if (playing) step(); else clearTimeout(timer); },
        full() { (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()).catch(() => {}); },
        mute() {
            S.loud = ! (S.loud && song() && ! audio.paused);
            if (S.loud && ! song()) {
                if (setup.songs.length) S.song = String(setup.songs[0].id);
                else { if ($('set').hidden) acts.set(); $('set-muzik').scrollIntoView(); }
            }
            sing().then(paint);
        },
        set() {
            const box = $('set');
            box.hidden = ! box.hidden;
            if (box.hidden) return void $('bar').querySelector('[data-do=set]')?.focus({ preventScroll: true });
            draws();
            box.querySelector('header button').focus({ preventScroll: true });
        },
        sample: () => demo(! sample),
        back() { S.at = null; paint(); },
        nologo() { S.logo = ''; paint(); },
        reset() { S = plain(); sing(); restyle(); },
    };

    document.addEventListener('click', (event) => {
        const el = event.target.closest('#bar button, #set button, #contoh button');
        if (! el) return;
        const [name, value] = Object.entries(el.dataset)[0];
        const area = el.closest('[id]').id;
        ({
            do: () => acts[value](),
            style() {
                if (style() !== value) { [S.style, S.base] = [value, server]; S.at = null; restyle(); }
                if (empty() && ! sample) demo(true);
            },
            bg() { S.bg = { ...S.bg, [style()]: value }; paint(); },
            lang() { S.lang = value; paint(); lucky.words(); },
            size() { S.size = Math.max(1, Math.min(8, S.size + Number(value))); paint(); },
        })[name]();
        // Panel dilukis semula, jadi fokus papan kekunci dikembalikan kepada butang yang sama.
        if (! el.isConnected) $(area).querySelector(`[data-${name}="${value}"]`)?.focus({ preventScroll: true });
    });
    $('set').addEventListener('input', ({ target }) => {
        const key = target.dataset.key;
        if (! key) return;
        S[key] = target.type === 'checkbox' ? target.checked : target.type === 'range' ? Number(target.value) : target.value;
        if (key === 'vol') audio.volume = S.vol / 100;
        if (key === 'secs') { $('o-secs').textContent = t('seconds').replace(':n', S.secs); body.style.setProperty('--lama', `${dwell()}ms`); plan(); }
        if (key === 'song') { S.loud = !! S.song; trouble = false; sing(); }
        if (key === 'wish') { const now = queue[0]?.wish || queue[0]?.words; used = queue.slice(0, used).filter(alive).length; queue = queue.filter(alive); speak(); if (now || style() === 'album') redraw(); }
        if (key === 'cap' || key === 'move') { body.classList.toggle('sk-tenang', ! S.move); if (key === 'cap' && ! empty()) redraw(); }
        words();
        save();
    });
    $('set').addEventListener('change', async ({ target }) => {
        const file = target.files?.[0];
        if (! file) return;
        if (target.dataset.file === 'own') {
            if (own) URL.revokeObjectURL(own.url);
            own = { name: file.name, url: URL.createObjectURL(file) };
            [S.song, S.loud, trouble] = ['own', true, false];
            await sing();
        } else {
            // Dikecilkan supaya muat dalam storan pelayar.
            const image = await createImageBitmap(file).catch(() => null);
            if (! image) return;
            const canvas = document.createElement('canvas');
            const scale = Math.min(1, 700 / Math.max(image.width, image.height));
            [canvas.width, canvas.height] = [Math.round(image.width * scale), Math.round(image.height * scale)];
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            S.logo = canvas.toDataURL('image/webp', .9);
        }
        paint();
    });

    /* Seret kod QR ke mana-mana. */
    const qr = $('kod');
    qr.prepend(document.querySelector('.sk-qr svg').cloneNode(true));
    qr.addEventListener('pointerdown', (event) => {
        if (framed) return;
        const box = qr.getBoundingClientRect();
        const [dx, dy] = [event.clientX - box.left, event.clientY - box.top];
        qr.setPointerCapture(event.pointerId);
        const move = (now) => {
            S.at = { x: Math.max(0, Math.min(innerWidth - box.width, now.clientX - dx)) / innerWidth * 100, y: Math.max(0, Math.min(innerHeight - box.height, now.clientY - dy)) / innerHeight * 100 };
            words();
        };
        const end = () => { qr.removeEventListener('pointermove', move); save(); };
        qr.addEventListener('pointermove', move);
        qr.addEventListener('lostpointercapture', end, { once: true });
    });

    /* Bar kekal seminit semasa skrin baru dibuka, supaya petugas dewan sempat nampak. Selepas itu ia muncul apabila tetikus digerakkan sahaja. */
    const opened = Date.now();
    let begun = false;
    let still;
    const stir = () => {
        begun ||= !! document.fullscreenElement;
        body.classList.remove('sk-still');
        clearTimeout(still);
        still = setTimeout(() => $('set').hidden ? body.classList.add('sk-still') : stir(), begun ? 4000 : Math.max(4000, opened + 60000 - Date.now()));
    };
    ['pointermove', 'pointerdown', 'keydown', 'fullscreenchange'].forEach((name) => document.addEventListener(name, stir));
    document.addEventListener('fullscreenchange', tools);
    if (! framed) {
        // Klik dua kali di mana-mana atau kekunci F, seperti pemain video.
        document.addEventListener('dblclick', (event) => event.target.closest('#bar, #set, #kod, #contoh') || document.fullscreenEnabled && acts.full());
        document.addEventListener('keydown', (event) => {
            if (event.repeat || event.ctrlKey || event.metaKey || event.altKey || event.target.matches('input:not([type=checkbox]), select')) return;
            const key = event.key.length === 1 ? event.key.toLowerCase() : event.key;
            if (key === 'Escape') { if (! $('set').hidden) acts.set(); }
            else if (key === ' ') { if (! event.target.closest('button, input') && ! empty()) { event.preventDefault(); acts.play(); } }
            else if (key === 'f') { if (document.fullscreenEnabled) acts.full(); }
            else if (key === 'm' || key === 's') acts[key === 'm' ? 'mute' : 'set']();
            else if (! empty() && (key === 'ArrowLeft' || key === 'ArrowRight')) step(key === 'ArrowLeft');
        });
    }

    /* ---------- Kiraan detik ---------- */
    const clock = $('detik'), face = clock.querySelector('b');
    let target = { until: setup.until, year: setup.year }, beat;
    const tick = () => {
        clearTimeout(beat);
        const left = target.until ? Math.ceil((target.until - drift - Date.now()) / 1000) : -CHEER;
        const two = (n) => String(n).padStart(2, '0');
        clock.hidden = left <= -CHEER;
        // Sepuluh saat terakhir dan ucapan selepasnya memenuhi skrin, supaya seluruh dewan boleh mengira bersama.
        clock.dataset.state = left > 10 ? 'wait' : left > 0 ? 'last' : 'done';
        body.dataset.detik = clock.hidden ? '' : clock.dataset.state;
        const text = left > 10 ? `${left >= 3600 ? `${Math.floor(left / 3600)}:` : ''}${two(Math.floor(left / 60) % 60)}:${two(left % 60)}`
            : left > 0 ? String(left) : t(target.year ? 'count.year' : 'count.done').replace(':y', target.year);
        if (face.textContent !== text) face.textContent = text;
        if (left > -CHEER) beat = setTimeout(tick, 1000 - (((Date.now() + drift - target.until) % 1000) + 1000) % 1000 + 5);
    };
    /** Tarikh acara dibetulkan semasa skrin terbuka: kiraan bertukar tanpa memuat semula halaman. */
    const retime = (next) => {
        if (! next || next.until === target.until) return;
        target = next;
        tick();
    };
    tick();

    /* ---------- Pelayan ---------- */
    /** Jika talian dewan terputus, gambar yang sudah ada terus berputar sementara skrin mencuba lagi. */
    const ask = async (wait = ASK) => {
        let next = ASK;
        try {
            const reply = await fetch(`${setup.feed}?v=${version}`, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(15000) });
            // Alamat sudah ditukar atau majlis sudah tamat.
            if ([404, 410].includes(reply.status)) return void location.reload();
            if (reply.status === 200) {
                const news = await reply.json();
                version = news.version;
                real = news.items;
                redeck(real.decor);
                retime(real.clock);
                lot();
                if (server !== real.style) { server = real.style; restyle(); }
                // Gambar sebenar pertama menamatkan gambar contoh.
                if (! sample) take(real);
                else if (real.photos.length) demo(false);
            } else if (! reply.ok) throw new Error(reply.status);
        } catch {
            next = Math.min(wait * 1.5, 30000);
        }
        setTimeout(ask, next, next);
    };

    /** Komputer dewan tidak patut tidur di tengah majlis. */
    const awake = () => document.visibilityState === 'visible' && navigator.wakeLock?.request('screen').catch(() => {});

    // Penyunting di dashboard menunjukkan perubahan sebelum ia disimpan.
    body.classList.toggle('sk-susun', framed);
    if (framed) addEventListener('message', ({ origin, data }) => { if (origin === location.origin && data?.hiasan) redeck(data.hiasan); });
    if (framed) new ResizeObserver(tell).observe($('nama'));
    deck();
    paint();
    stir();
    begin(real);
    lot();
    if (S.loud) sing();
    if (setup.feed) setTimeout(ask, ASK);
    addEventListener('resize', () => { squeeze(); if (! empty()) look.center?.(); });
    document.fonts.ready.then(squeeze);
    awake();
    document.addEventListener('visibilitychange', awake);
};

if (setup) start();

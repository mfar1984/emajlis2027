import { calm } from './motion';

/*
 | Skrin dewan. Gambar baharu didahulukan, kemudian semua gambar berputar mengikut giliran.
 | Gambar utama bergerak ke petak kecil apabila gambar seterusnya masuk.
 */
const PHOTO = 8000; // Masa satu gambar menjadi gambar utama
const BUSY = 5000; // Apabila banyak gambar baharu sedang menunggu
const ASK = 6000; // Jarak antara pertanyaan kepada pelayan

const stage = document.getElementById('gambar');
const wish = document.getElementById('ucapan');
const full = document.getElementById('penuh');
const setup = JSON.parse(document.getElementById('tetapan')?.textContent ?? 'null');

/** Senarai yang berputar: yang baru tiba dahulu, kemudian yang paling lama tidak kelihatan. */
const turns = () => {
    const last = new Map();
    let items = [];
    let turn = 0;
    let begun = false;
    return {
        set(next) {
            // Yang sudah ada semasa skrin dibuka mengambil giliran biasa. Hanya yang tiba selepas itu memotong barisan.
            if (! begun) next.forEach((item, at) => last.set(item.id, at - next.length));
            begun = true;
            items = next;
            const ids = new Set(next.map((item) => item.id));
            [...last.keys()].forEach((id) => ids.has(id) || last.delete(id));
        },
        has: (id) => items.some((item) => item.id === id),
        fresh: () => items.filter((item) => ! last.has(item.id)).length,
        next(skip = []) {
            const waiting = items.filter((item) => ! skip.includes(item.id));
            // Senarai bermula dengan yang terbaharu, tetapi yang baru tiba ditunjukkan mengikut turutan ia dihantar.
            const item = waiting.findLast((each) => ! last.has(each.id)) ?? waiting.sort((a, b) => last.get(a.id) - last.get(b.id))[0];
            if (item) last.set(item.id, ++turn);
            return item;
        },
    };
};

const photos = turns();
const wishes = turns();
let shown = []; // Gambar utama dahulu, kemudian petak kecil
let version = setup?.version;

const load = async (photo) => {
    const image = new Image();
    image.src = photo.url;
    image.alt = '';
    try {
        await image.decode();
    } catch {
        return null;
    }
    const frame = document.createElement('figure');
    frame.style.viewTransitionName = `gambar-${photo.id}`;
    const name = document.createElement('figcaption');
    name.textContent = [photo.name && setup.from.replace(':name', photo.name), photo.table].filter(Boolean).join(', ');
    frame.append(image, ...name.textContent ? [name] : []);
    return { id: photo.id, frame, wide: image.naturalWidth > image.naturalHeight };
};

const paint = (move = true) => {
    const draw = () => {
        const wide = shown[0]?.wide;
        shown.splice(wide ? 5 : 3);
        stage.dataset.lead = wide ? 'wide' : 'tall';
        stage.dataset.count = shown.length;
        document.body.toggleAttribute('data-empty', ! shown.length);
        stage.replaceChildren(...shown.map((photo) => photo.frame));
        fit();
    };
    if (! move || ! document.startViewTransition || calm() || document.hidden) return draw();
    // Peralihan yang dipotong oleh peralihan seterusnya bukan ralat.
    document.startViewTransition(draw).ready.catch(() => {});
};

/** Muat gambar seterusnya. Semasa petak mula-mula diisi (move = false), gambar terbaharu kekal sebagai gambar utama. Gambar yang disorok semasa ia dimuatkan tidak dipaparkan. */
const advance = async (move = true) => {
    const photo = photos.next(shown.map((each) => each.id));
    const next = photo && await load(photo);
    if (next && photos.has(next.id) && ! shown.some((each) => each.id === next.id)) shown[move ? 'unshift' : 'push'](next);
    // Semua gambar sudah berada di skrin, atau talian terputus: yang ada bertukar tempat.
    else if (move && ! next && shown.length > 1) shown.unshift(shown.pop());
    else return false;
    paint(move);
    return true;
};

/** Isi semua petak sekali gus, supaya skrin tidak separuh kosong pada mulanya atau selepas gambar dibuang. */
const fill = async () => {
    for (let tries = 0; tries < 5 && shown.length < (shown[0]?.wide ? 5 : 3) && await advance(false); tries++);
};

const play = async () => {
    await advance();
    setTimeout(play, ! shown.length ? 1500 : photos.fresh() > 5 ? BUSY : PHOTO);
};

/** Ucapan panjang dikecilkan sehingga muat, kerana tiada siapa boleh menatal skrin dewan. */
const fit = () => {
    const text = wish.firstElementChild;
    text.style.fontSize = '';
    for (let size = parseFloat(getComputedStyle(text).fontSize); size > 12 && text.scrollHeight > text.clientHeight + 1; size *= .94) text.style.fontSize = `${size}px`;
};

let current = null;
let turning;
const speak = () => {
    clearTimeout(turning);
    const next = wishes.next([current?.id]) ?? (current && wishes.has(current.id) ? current : null);
    if (next !== current) {
        current = next;
        wish.hidden = ! next;
        if (next) {
            const [text, name] = wish.children;
            text.textContent = next.text;
            name.textContent = next.name;
            wish.dataset.size = next.text.length > 260 ? 's' : next.text.length > 110 ? 'm' : 'l';
            fit();
            wish.getAnimations().forEach((each) => each.cancel());
            if (! calm()) wish.animate([{ opacity: 0, translate: '0 2vh' }, { opacity: 1, translate: '0 0' }], { duration: 700, easing: 'ease-out' });
        }
    }
    turning = setTimeout(speak, next ? 7000 + next.text.length * 45 : 2000);
};

const take = (items) => {
    photos.set(items.photos);
    wishes.set(items.wishes);
    // Yang disorok atau dipadam hilang serta-merta, tanpa menunggu giliran.
    const left = shown.filter((photo) => photos.has(photo.id));
    if (left.length < shown.length) {
        shown = left;
        paint();
        fill();
    }
    if (current && ! wishes.has(current.id)) speak();
};

/** Jika talian dewan terputus, gambar yang sudah ada terus berputar sementara skrin mencuba lagi. */
const ask = async (wait = ASK) => {
    let next = ASK;
    try {
        const reply = await fetch(`${setup.feed}?v=${version}`, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(15000) });
        // Alamat sudah ditukar atau majlis sudah tamat.
        if ([404, 410].includes(reply.status)) return void location.reload();
        if (reply.status === 200) {
            const fresh = await reply.json();
            take(fresh.items);
            version = fresh.version;
        } else if (! reply.ok) throw new Error(reply.status);
    } catch {
        next = Math.min(wait * 1.5, 30000);
    }
    setTimeout(ask, next, next);
};

/** Komputer dewan tidak patut tidur di tengah majlis. */
const awake = () => document.visibilityState === 'visible' && navigator.wakeLock?.request('screen').catch(() => {});

if (setup) {
    take(setup.items);
    (async () => {
        await fill();
        setTimeout(play, shown.length ? PHOTO : 1500);
    })();
    speak();
    if (setup.feed) setTimeout(ask, ASK);
    addEventListener('resize', fit);
    document.fonts.ready.then(fit);
    awake();
    document.addEventListener('visibilitychange', awake);

    // Butang kekal seminit semasa skrin baru dibuka, supaya krew dewan sempat nampak. Selepas itu ia muncul apabila tetikus digerakkan sahaja.
    const opened = Date.now();
    let begun = false;
    let still;
    const stir = () => {
        begun ||= !! document.fullscreenElement;
        document.body.classList.remove('sk-still');
        full.hidden = ! document.fullscreenEnabled || !! document.fullscreenElement || window !== top;
        clearTimeout(still);
        still = setTimeout(() => document.body.classList.add('sk-still'), begun ? 4000 : Math.max(4000, opened + 60000 - Date.now()));
    };
    ['pointermove', 'pointerdown', 'keydown', 'fullscreenchange'].forEach((name) => document.addEventListener(name, stir));
    const toggle = () => {
        if (document.fullscreenElement) document.exitFullscreen().catch(() => {});
        else if (! full.hidden) document.documentElement.requestFullscreen().catch(() => {});
    };
    full.addEventListener('click', toggle);
    // Klik dua kali di mana-mana atau kekunci F, seperti pemain video.
    document.addEventListener('dblclick', (event) => full.contains(event.target) || toggle());
    document.addEventListener('keydown', (event) => {
        if (event.key.toLowerCase() === 'f' && ! event.repeat && ! event.ctrlKey && ! event.metaKey && ! event.altKey) toggle();
    });
    stir();
}

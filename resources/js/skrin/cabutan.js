import { esc } from './gaya';
import { stadium } from './kilau';

/*
 | Cabutan bertuah di atas mana-mana gaya. Pelayan sudah memilih pemenangnya; di sini gambar berputar lalu berhenti padanya.
 */
const TILES = 34; // Gambar pada jalur, dan pemenang berada di tempat keempat dari hujung
const STOP = TILES - 4;

/**
 * @param {HTMLElement} box
 * @param {{ t: (key: string) => string, move: () => boolean, now: () => number, address: (item: object) => object, photos: () => object[], load: (url: string) => Promise<HTMLImageElement|null> }} view
 * @returns {{ set: (draw: object|null) => boolean, words: () => void }} set memulangkan true selagi cabutan memenuhi skrin
 */
export default (box, { t, move, now, address, photos, load }) => {
    let draw = null;
    let turn = 0;
    let shown = false;
    const wait = (ms) => new Promise((done) => setTimeout(done, ms));
    const name = () => draw.name || t('draw.photo');
    const head = (key) => `<header><p>${esc(t('draw'))}</p><h2>${esc(t(key))}</h2>${draw.prize ? `<b>${esc(draw.prize)}</b>` : ''}</header>`;

    /** Pemenang: polaroid besar, nama, hadiah dan konfeti. */
    const reveal = (photo) => {
        shown = true;
        box.dataset.tahap = 'menang';
        const wide = photo ? photo.naturalWidth / photo.naturalHeight : 1;
        box.innerHTML = `<canvas></canvas><div class="sk-juara" style="--r:${wide}">${photo ? `<figure><img src="${esc(photo.src)}" alt=""></figure>` : ''}
            <div><p>${esc(t('draw.won'))}</p><h2 class="sk-hand" style="--n:${Math.max(12, Math.min(34, name().length))}">${esc(name())}</h2>${draw.table ? `<span>${esc(draw.table)}</span>` : ''}${draw.prize ? `<b>${esc(draw.prize)}</b>` : ''}
            ${photo ? `<small>${esc(t('draw.show'))}</small>` : ''}</div></div>`;
        const party = stadium(box.querySelector('canvas'), { move, moment: () => 'last' });
        if (! move()) return;
        requestAnimationFrame(() => party.greet(true));
        box.querySelector('.sk-juara').animate([{ transform: 'scale(.55)', opacity: 0 }, { transform: 'scale(1.04)', opacity: 1, offset: .7 }, { transform: 'none' }], { duration: 900, easing: 'cubic-bezier(.2,.8,.3,1)' });
    };

    const run = async () => {
        const mine = ++turn;
        const { at, spin } = draw;
        shown = false;
        box.hidden = false;
        box.dataset.tahap = 'pusing';
        box.innerHTML = head('draw.soon');
        const mark = draw.photo && address({ id: draw.photo });
        const full = mark ? load(mark.url) : Promise.resolve(null);

        // Skrin yang dibuka semula selepas cabutan terus menunjukkan pemenang.
        if (move() && now() < at + spin - 2500) {
            const pool = photos().filter((item) => item.id !== draw.photo).sort(() => Math.random() - .5).slice(0, TILES);
            const small = (await Promise.all([...pool.map((item) => address(item).small), ...mark ? [mark.small] : []].map(load))).map((image) => image?.src);
            if (mine !== turn) return;
            const last = mark ? small.pop() : null;
            const some = small.filter(Boolean);
            const tiles = Array.from({ length: TILES }, (_, i) => (i === STOP ? last : null) ?? some[i % some.length] ?? last);
            if (tiles.every(Boolean)) {
                box.innerHTML = `${head('draw.soon')}<div class="sk-putar"><i></i><div>${tiles.map((src) => `<figure><img src="${esc(src)}" alt=""></figure>`).join('')}</div></div>`;
                const strip = box.querySelector('.sk-putar > div');
                const step = strip.children[1].getBoundingClientRect().left - strip.children[0].getBoundingClientRect().left;
                const left = Math.max(1500, at + spin - now() - 700);
                // Jam yang sama pada setiap skrin, jadi semuanya bermula dan berhenti serentak.
                const start = Math.max(0, Math.min(at - now(), left - 1500));
                strip.animate([{ transform: 'translateX(0)' }, { transform: `translateX(${-STOP * step}px)` }], { duration: left - start, delay: start, easing: 'cubic-bezier(.12,.62,.12,1)', fill: 'both' });
            }
        }
        await wait(Math.max(0, at + spin - now()));
        const photo = await full;
        if (mine === turn) reveal(photo);
    };

    return {
        set(next) {
            if (next?.id !== draw?.id) {
                draw = next;
                turn++;
                if (draw) run();
                else { box.hidden = true; box.replaceChildren(); }
            } else if (draw && draw.photo !== next.photo) {
                // Gambar pemenang disorok oleh tuan rumah: namanya kekal, gambarnya hilang serta-merta.
                draw = next;
                if (shown) reveal(null);
                else run();
            }
            return !! draw;
        },
        words() { if (draw && shown) { const image = box.querySelector('.sk-juara img'); reveal(image); } },
    };
};

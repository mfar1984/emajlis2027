/*
 | Gaya tayangan. Setiap gaya ada open() untuk melukis latarnya, show(list, back) untuk menunjukkan
 | item pertama dalam senarai, dan drop(ada) untuk membuang gambar yang sudah disorok.
 | show() memulangkan berapa item yang digunakan, kerana album menunjukkan beberapa sekali gus.
 | Item: { id, url, small, r (lebar dibahagi tinggi), name, table, fresh } atau { id, wish, name }.
 */
export const esc = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const who = (item) => [item.name, item.table].filter(Boolean).join(', ');
const image = (item, kind = '') => `<img ${kind} src="${esc(item.url)}" alt="">`;
const small = (item, more = '') => `<img src="${esc(item.small)}" alt="" ${more}>`;
const wide = (item) => item.r > 1.1;

/** Tiada siapa boleh menatal skrin dewan, jadi ucapan panjang dikecilkan sehingga muat. */
const fit = (text, most) => {
    text.style.fontSize = '';
    for (let size = parseFloat(getComputedStyle(text).fontSize); size > 12 && text.offsetHeight > most; size *= .94) text.style.fontSize = `${size * .94}px`;
};

/**
 * @param {HTMLElement} stage
 * @param {{ cap: () => boolean, move: () => boolean, t: (key: string) => string, name: string }} view
 */
export default function styles(stage, view) {
    const tag = (item) => item.fresh ? `<span class="sk-tag">${esc(view.t('fresh'))}</span>` : '';
    const go = (el, frames, ms, more = {}) => el.animate(frames, { duration: view.move() ? ms : 1, easing: 'cubic-bezier(.3,.7,.2,1)', fill: 'both', ...more });
    const after = (animation, run) => animation.finished.then(run, () => {});

    /* ---------- 1. Tali lampu ---------- */
    const SLOTS = 8; // Gambar pada setiap tali
    const sag = (at) => { const u = (at % 4) / 4; return 24 * u * (1 - u); }; // Tali melendut di antara dua tiang, dalam unit --u
    const lampu = {
        slots: SLOTS,
        open(list) {
            const row = (from, top, turn) => {
                let html = `<svg viewBox="0 0 800 60" preserveAspectRatio="none">${[0, 400].map((x) => `<path vector-effect="non-scaling-stroke" d="M${x} 0Q${x + 200} 120 ${x + 400} 0"/>`).join('')}</svg>`;
                for (let i = 0; i < SLOTS; i++) {
                    html += `<div class="sk-gantung" data-slot="${from + i}" style="left:${(i + .5) * 12.5}%;top:calc(${sag(i + .5)} * var(--u));animation-delay:${-i * 1.3}s" hidden></div>`;
                    html += `<i class="sk-mentol" style="left:${i * 12.5}%;top:calc(${sag(i)} * var(--u));animation-delay:${-(i * 14 % 5)}s"></i>`;
                }
                // Tiga salinan ruas yang sama, supaya tali kelihatan tidak berhenti.
                return `<div class="sk-tali ${turn}" style="top:${top}">${`<div class="sk-ruas">${html}</div>`.repeat(3)}</div>`;
            };
            const glow = Array.from({ length: 12 }, (_, i) => `<i style="left:${(i * 37) % 97}%;top:${(i * 23) % 82}%;width:${5 + i * 5 % 8}vh;height:${5 + i * 5 % 8}vh;opacity:${.25 + i % 4 * .13};animation-delay:${-i * 2}s"></i>`).join('');
            const leaf = Array.from({ length: 201 }, (_, i) => `L${i * 5} ${(80 + Math.sin(i * .11) * 24 + Math.sin(i * .043 + 1) * 28 - Math.abs(Math.sin(i * .47)) * 16 - Math.abs(Math.sin(i * 1.31)) * 6).toFixed(1)}`).join('');
            stage.innerHTML = `<div class="sk-taman">${glow}<svg class="sk-daun" viewBox="0 0 1000 200" preserveAspectRatio="none"><path d="M0 200${leaf}L1000 200z"/></svg></div>${row(0, '7vh', '')}${row(SLOTS, '55vh', 'sk-balik')}`;
            this.fillUp(list);
        },
        fillUp(list) {
            this.hero = null;
            this.hung = Array(this.slots * 2).fill(null); // Id gambar pada setiap tempat, dan giliran ia digantung
            this.turn = 0;
            list.filter((item) => ! item.wish).slice(0, this.slots * 2).forEach((item) => this.hang(item));
        },
        /** Gantung pada tempat kosong, atau gantikan yang paling lama tergantung. Kedua-dua tali diisi berselang-seli. */
        hang(item) {
            if (this.hung.some((each) => each?.id === item.id)) return;
            const order = this.hung.map((_, i) => (i % 2 ? this.slots : 0) + (i >> 1) * 3 % this.slots);
            const at = order.find((i) => ! this.hung[i]) ?? order.reduce((a, b) => this.hung[a].turn <= this.hung[b].turn ? a : b);
            this.hung[at] = { id: item.id, turn: ++this.turn };
            stage.querySelectorAll(`[data-slot="${at}"]`).forEach((spot) => this.fix(spot, item));
        },
        room() { return this.hung.includes(null); },
        fix(spot, item) {
            const w = wide(item) ? 14.5 : 11;
            spot.hidden = false;
            spot.style.setProperty('--w', `calc(${w} * var(--u))`);
            spot.innerHTML = `<i class="sk-klip"></i>${small(item, `style="height:calc(${wide(item) ? w / 1.4 : w * 1.12} * var(--u))"`)}<p class="sk-hand">${view.cap() ? esc(item.name) : ''}</p>`;
        },
        clear(spot) {
            spot.hidden = true;
            spot.replaceChildren();
        },
        drop(has) {
            this.hung.forEach((each, at) => {
                if (! each || has(each.id)) return;
                this.hung[at] = null;
                stage.querySelectorAll(`[data-slot="${at}"]`).forEach((spot) => this.clear(spot));
            });
        },
        show([item], back) {
            const old = this.hero;
            const el = document.createElement('article');
            if (item.wish) {
                el.className = 'sk-utama sk-surat sk-hand';
                el.innerHTML = `<i class="sk-klip"></i><blockquote>${esc(item.wish)}</blockquote><p>${esc(item.name)}</p>`;
            } else {
                const h = wide(item) ? Math.min(41, 45.4 / item.r + 9) : 48;
                el.className = 'sk-utama';
                el.style.cssText = `--h:calc(${h} * var(--u));--w:calc(${Math.min(48, (h - 9) * item.r + 2.6)} * var(--u))`;
                el.innerHTML = `<i class="sk-klip"></i>${tag(item)}${image(item)}<footer>${view.cap() ? `<p class="sk-hand">${esc(item.name)}</p><p>${esc(item.table)}</p>` : ''}</footer>`;
                this.hang(item);
            }
            stage.append(el);
            if (item.wish) {
                fit(el.querySelector('blockquote'), innerHeight * .5);
                el.style.setProperty('--h', `${el.offsetHeight}px`);
            }
            this.hero = el;
            const side = back ? -1 : 1;
            go(el, [{ transform: 'translateY(-125vh) rotate(0)', offset: 0 }, { transform: `translateY(2vh) rotate(${3 * side}deg)`, offset: .45 }, { transform: `translateY(-.6vh) rotate(${-2.2 * side}deg)`, offset: .65 }, { transform: `translateY(0) rotate(${1.4 * side}deg)`, offset: .83 }, { transform: `rotate(${-.8 * side}deg)` }], 1900, { easing: 'ease-in-out' });
            if (old) after(go(old, [{ transform: `rotate(${-.8 * side}deg)`, opacity: 1 }, { transform: `translate(${-42 * side}vw, -34vh) scale(.24) rotate(${-7 * side}deg)`, opacity: 1, offset: .85 }, { transform: `translate(${-46 * side}vw, -37vh) scale(.2)`, opacity: 0 }], 1100), () => old.remove());
            return 1;
        },
    };

    /* ---------- 2. Tirai songket ---------- */
    const songket = {
        open() {
            stage.innerHTML = '<div class="sk-tirai"></div><div class="sk-jalur"><div></div></div>';
            this.flip = false;
            this.first = true;
        },
        drop() {},
        strip(list) {
            const strip = stage.querySelector('.sk-jalur > div');
            strip.innerHTML = list.slice(0, 12).map((item, i) => `<figure>${item.wish ? `<q>${esc(item.wish.length > 48 ? `${item.wish.slice(0, 46)}…` : item.wish)}</q>` : small(item)}${i ? '' : '<i></i>'}</figure>`).join('');
            return strip;
        },
        show(list, back) {
            const [item] = list;
            const el = document.createElement('article');
            this.flip = ! this.flip;
            if (item.wish) {
                el.className = 'sk-syot sk-ucap';
                el.innerHTML = `<div class="sk-kata"><h2>${esc(item.wish)}</h2><p>${esc(item.name)}</p></div>`;
            } else {
                el.className = `sk-syot ${wide(item) ? 'sk-lebar' : 'sk-tegak'} ${this.flip ? 'sk-b' : ''}`;
                const photo = image(item, 'class="sk-dekat"');
                el.innerHTML = `${wide(item) ? photo : `${small(item, 'class="sk-kabur"')}<div class="sk-panel">${photo}</div>`}<div class="sk-kata">${tag(item)}${view.cap() ? `<h2>${esc(item.name)}</h2><p>${esc(item.table)}</p>` : ''}</div>`;
            }
            const old = [...stage.querySelectorAll('.sk-syot')];
            const curtain = stage.querySelector('.sk-tirai');
            curtain.before(el);
            const words = el.querySelector('.sk-kata');
            if (item.wish) fit(words.firstElementChild, words.clientHeight * .78);
            if (! this.first) {
                // Songket melintasi skrin, dan gambar baharu terbuka betul-betul di belakangnya.
                const easing = 'cubic-bezier(.6,.05,.3,1)';
                const path = back ? ['translateX(110vw)', 'translateX(-36vw)'] : ['translateX(-36vw)', 'translateX(110vw)'];
                const clip = back ? ['inset(0 0 0 123%)', 'inset(0 0 0 -23%)'] : ['inset(0 123% 0 0)', 'inset(0 -23% 0 0)'];
                go(curtain, path.map((transform) => ({ transform })), 1500, { easing });
                after(go(el, clip.map((clipPath) => ({ clipPath })), 1500, { easing }), () => old.forEach((each) => each.remove()));
            }
            go(words, [{ opacity: 0, transform: 'translateY(3vh)' }, { opacity: 1, transform: 'none' }], 900, { delay: this.first || ! view.move() ? 0 : 900 });
            const strip = this.strip(list);
            if (! this.first) go(strip, [{ transform: `translateX(calc(${back ? -13.2 : 13.2} * var(--u)))` }, { transform: 'none' }], 900);
            this.first = false;
            return 1;
        },
    };

    /* ---------- 3. Album pengantin ---------- */
    const album = {
        open() {
            const petals = Array.from({ length: 16 }, (_, i) => `<i class="sk-kelopak" style="left:${(i * 41) % 100}%;scale:${.6 + i % 5 * .18};animation-duration:${13 + i * 5 % 11}s;animation-delay:${-i * 2.3}s"></i>`).join('');
            stage.innerHTML = `<div class="sk-kain"></div><div class="sk-buku"><div class="sk-muka sk-l"></div><div class="sk-muka sk-r"></div></div>${petals}`;
            this.first = true;
        },
        drop() {},
        /** Satu muka surat mengambil satu ucapan, satu gambar, atau dua gambar melintang. Tanpa item, ia menunjukkan nama majlis. */
        page([a, b], odd) {
            const photo = (item, box, turn) => `<figure class="sk-foto" style="${box};rotate:${turn}deg">${tag(item)}${image(item)}</figure>`;
            const note = (item, box) => view.cap() ? `<p class="sk-nota sk-hand" style="${box}">${esc(item.name)}<small>${esc(item.table)}</small></p>` : '';
            if (! a) return [`<figure class="sk-puisi"><blockquote class="sk-tajuk">${esc(view.name)}</blockquote></figure>`, 0];
            if (a.wish) return [`<figure class="sk-puisi sk-hand"><blockquote>${esc(a.wish)}</blockquote><figcaption>${esc(a.name)}</figcaption></figure>`, 1];
            if (wide(a) && ! a.fresh && b && ! b.wish && ! b.fresh && wide(b)) return [photo(a, 'left:7%;top:6%;width:72%;height:39%', -2) + photo(b, 'right:7%;top:51%;width:72%;height:39%', 1.6) + note(a, 'right:2%;top:14%;width:18%;font-size:calc(1.75*var(--p))') + note(b, 'left:2%;top:64%;width:18%;font-size:calc(1.75*var(--p))'), 2];
            if (wide(a)) return [photo(a, 'left:5.5%;top:12%;width:89%;height:57%', odd ? 1.4 : -1.4) + note(a, 'left:8%;right:8%;top:76%'), 1];
            return [photo(a, a.r > .9 ? 'left:11%;top:9%;width:78%;height:63%' : 'left:16%;top:6%;width:68%;height:74%', odd ? -1.2 : 1.2) + note(a, `left:8%;right:8%;top:${a.r > .9 ? 78 : 84}%`), 1];
        },
        show(list, back) {
            const [left, n] = this.page(list, false);
            const [right, m] = this.page(list.slice(n), true);
            const book = stage.querySelector('.sk-buku');
            // Helaian yang belum habis diselak digantikan oleh helaian baharu.
            book.querySelectorAll('.sk-helai').forEach((each) => each.remove());
            const [L, R] = book.querySelectorAll('.sk-muka');
            const lay = (page, html) => {
                page.innerHTML = html;
                const text = page.querySelector('blockquote');
                if (text) fit(text, page.clientHeight * .6);
            };
            if (this.first || ! view.move()) {
                lay(L, left);
                lay(R, right);
            } else {
                const leaf = document.createElement('div');
                leaf.className = 'sk-helai';
                // Maju: helaian kanan yang lama diselak ke kiri. Undur: sebaliknya.
                leaf.innerHTML = '<div class="sk-muka sk-r"></div><div class="sk-muka sk-l"></div>';
                book.append(leaf);
                lay(leaf.firstChild, back ? right : R.innerHTML);
                lay(leaf.lastChild, back ? L.innerHTML : left);
                lay(back ? L : R, back ? left : right);
                const turn = ['rotateY(0deg)', 'rotateY(-180deg)'];
                if (back) turn.reverse();
                after(go(leaf, turn.map((transform) => ({ transform })), 1500, { easing: 'cubic-bezier(.45,.05,.3,1)' }), () => {
                    if (! leaf.isConnected) return;
                    lay(back ? R : L, back ? right : left);
                    leaf.remove();
                });
            }
            this.first = false;
            return n + m;
        },
    };

    /* ---------- 4. Dinding Polaroid ---------- */
    const WALL = 10; // Keping pada setiap baris
    const tape = '<i class="sk-pita"></i>';
    const dinding = {
        ...lampu,
        slots: WALL,
        open(list) {
            // Baris atas bergerak ke kanan dan baris bawah ke kiri. Tempat yang belum terisi ialah keping yang belum dicuci.
            const row = (from, turn) => {
                const html = Array.from({ length: WALL }, (_, i) => `<div class="sk-keping" data-slot="${from + i}" style="rotate:${[-2.2, 1.4, -.8, 2.3, -1.6][(i + from / 2) % 5]}deg;translate:0 ${[0, 1.1, -.5, .8, .2][i * 3 % 5]}vh">${tape}<div></div><p class="sk-hand"></p></div>`).join('');
                return `<div class="sk-tali sk-baris-${turn}">${`<div class="sk-deret">${html}</div>`.repeat(3)}</div>`;
            };
            stage.innerHTML = `<div class="sk-dinding"></div>${row(0, 'atas')}${row(WALL, 'bawah')}`;
            this.fillUp(list);
        },
        fix(spot, item) {
            spot.children[1].innerHTML = small(item);
            spot.children[2].textContent = view.cap() ? item.name ?? '' : '';
        },
        /** Majlis yang baru bermula: gambar yang ada diulang, dan ulangan itu yang pertama diganti oleh gambar baharu. */
        repeat(list) {
            if (list.length < 5) return;
            this.hung.forEach((each, at) => {
                if (each) return;
                const item = list[(at * 3 + 1) % list.length];
                this.hung[at] = { id: item.id, turn: 0 };
                stage.querySelectorAll(`[data-slot="${at}"]`).forEach((spot) => this.fix(spot, item));
            });
        },
        clear(spot) {
            spot.children[1].replaceChildren();
            spot.children[2].textContent = '';
        },
        show([item], back) {
            const old = this.hero;
            const el = document.createElement('article');
            if (item.wish) {
                el.className = 'sk-besar sk-surat sk-hand';
                el.innerHTML = `${tape}<blockquote>${esc(item.wish)}</blockquote><p>${esc(item.name)}</p>`;
            } else {
                // Lebar dan tinggi gambar mengikut bentuk asalnya, dalam unit --u.
                const h = Math.min(38, 47 / item.r);
                el.className = 'sk-besar';
                el.style.cssText = `--h:calc(${h} * var(--u));--w:calc(${h * item.r} * var(--u))`;
                el.innerHTML = `${tape}${tag(item)}<div>${image(item)}</div><footer>${view.cap() ? `<p class="sk-hand">${esc(item.name)}</p><p>${esc(item.table)}</p>` : ''}</footer>`;
                this.hang(item);
            }
            stage.append(el);
            if (item.wish) fit(el.querySelector('blockquote'), innerHeight * .5);
            this.hero = el;
            this.tilt = this.tilt === 1.6 ? -1.6 : 1.6;
            const [turn, side] = [this.tilt, back ? -1 : 1];
            el.dataset.turn = turn;
            // Keping baharu diletakkan senget di atas yang lama, kemudian menegak dan melekat.
            const at = 'translate(-50%, -50%)';
            go(el, [{ transform: `${at} translate(${-1.5 * side}vw, -5vh) rotate(${-7 * side}deg) scale(1.12)`, opacity: 0 }, { transform: `${at} translate(${-1.2 * side}vw, -4vh) rotate(${-6 * side}deg) scale(1.09)`, opacity: 1, offset: .18 }, { transform: `${at} rotate(${turn}deg)`, opacity: 1 }], 1000, { easing: 'cubic-bezier(.25,.8,.3,1)' });
            // Yang lama menunggu di bawahnya, kemudian menyelinap keluar ke baris atas atau bawah.
            if (old) {
                const up = Number(old.dataset.turn) > 0;
                after(go(old, [{ transform: `${at} rotate(${old.dataset.turn}deg)`, opacity: 1 }, { transform: `${at} translate(${(up ? 28 : -28) * side}vw, ${up ? -34 : 34}vh) rotate(${-3 * old.dataset.turn}deg) scale(.36)`, opacity: 1, offset: .8 }, { transform: `${at} translate(${(up ? 32 : -32) * side}vw, ${up ? -35 : 35}vh) scale(.33)`, opacity: 0 }], 1100, { delay: view.move() ? 600 : 0, easing: 'cubic-bezier(.5,0,.4,1)' }), () => old.remove());
            }
            return 1;
        },
    };

    return { lampu, songket, album, dinding };
}

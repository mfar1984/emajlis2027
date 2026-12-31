/*
 | Gaya tayangan. Setiap gaya ada open() untuk melukis latarnya, show(list, back) untuk menunjukkan
 | item pertama dalam senarai, dan drop(ada) untuk membuang gambar yang sudah disorok.
 | show() memulangkan berapa item yang digunakan, kerana album menunjukkan beberapa sekali gus.
 | Item: { id, url, small, r (lebar dibahagi tinggi), name, table, words (ucapan tetamu pada gambar itu, jika ada), fresh } atau { id, wish, name }.
 */
import { fireworks, stadium } from './kilau';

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
 * @param {{ cap: () => boolean, say: () => boolean, move: () => boolean, moment: () => string|undefined, t: (key: string) => string, name: string }} view
 */
export default function styles(stage, view) {
    const tag = (item) => item.fresh ? `<span class="sk-tag">${esc(view.t('fresh'))}</span>` : '';
    /** Ucapan yang ditulis bersama gambar. Ia dipaparkan dahulu, kemudian nama tetamu di hujungnya. */
    const says = (item) => view.say() && item.words;
    const said = (item) => `<q>${esc(item.words)}</q>${item.name ? `<b>${esc(item.name)}</b>` : ''}`;
    const foot = (item, hand = '') => says(item) ? `<p class="sk-ujar ${hand}">${said(item)}</p>${view.cap() && item.table ? `<p>${esc(item.table)}</p>` : ''}` : view.cap() ? `<p class="${hand}">${esc(item.name)}</p><p>${esc(item.table)}</p>` : '';
    /** `most` ialah bahagian tinggi skrin yang boleh diisi oleh ucapan itu. */
    const trim = (el, most) => { const words = el.querySelector('.sk-ujar q'); if (words) fit(words, innerHeight * most); };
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
                // Ucapan memerlukan kaki yang lebih tinggi, jadi gambarnya dikecilkan sedikit.
                const base = says(item) ? 15 : 9;
                const h = wide(item) ? Math.min(base + 32, 45.4 / item.r + base) : 48;
                el.className = 'sk-utama';
                el.style.cssText = `--h:calc(${h} * var(--u));--w:calc(${Math.min(48, (h - base) * item.r + 2.6)} * var(--u));--kaki:calc(${base} * var(--u))`;
                el.innerHTML = `<i class="sk-klip"></i>${tag(item)}${image(item)}<footer>${foot(item, 'sk-hand')}</footer>`;
                this.hang(item);
            }
            stage.append(el);
            trim(el, .15);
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
                el.innerHTML = `${wide(item) ? photo : `${small(item, 'class="sk-kabur"')}<div class="sk-panel">${photo}</div>`}<div class="sk-kata">${tag(item)}${says(item) ? `<h2>${esc(item.words)}</h2><p>${esc(who(item))}</p>` : view.cap() ? `<h2>${esc(item.name)}</h2><p>${esc(item.table)}</p>` : ''}</div>`;
            }
            const old = [...stage.querySelectorAll('.sk-syot')];
            const curtain = stage.querySelector('.sk-tirai');
            curtain.before(el);
            const words = el.querySelector('.sk-kata');
            if (item.wish) fit(words.firstElementChild, words.clientHeight * .78);
            else if (says(item)) fit(words.querySelector('h2'), innerHeight * (wide(item) ? .2 : .34));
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
            const note = (item, box) => says(item) ? `<p class="sk-nota sk-hand sk-ujar" style="${box}">${said(item)}</p>` : view.cap() ? `<p class="sk-nota sk-hand" style="${box}">${esc(item.name)}<small>${esc(item.table)}</small></p>` : '';
            if (! a) return [`<figure class="sk-puisi"><blockquote class="sk-tajuk">${esc(view.name)}</blockquote></figure>`, 0];
            if (a.wish) return [`<figure class="sk-puisi sk-hand"><blockquote>${esc(a.wish)}</blockquote><figcaption>${esc(a.name)}</figcaption></figure>`, 1];
            if (wide(a) && ! a.fresh && ! says(a) && b && ! b.wish && ! b.fresh && ! says(b) && wide(b)) return [photo(a, 'left:7%;top:6%;width:72%;height:39%', -2) + photo(b, 'right:7%;top:51%;width:72%;height:39%', 1.6) + note(a, 'right:2%;top:14%;width:18%;font-size:calc(1.75*var(--p))') + note(b, 'left:2%;top:64%;width:18%;font-size:calc(1.75*var(--p))'), 2];
            if (wide(a)) return [photo(a, 'left:5.5%;top:12%;width:89%;height:57%', odd ? 1.4 : -1.4) + note(a, 'left:8%;right:8%;top:76%'), 1];
            if (says(a)) return [photo(a, a.r > .9 ? 'left:14%;top:7%;width:72%;height:58%' : 'left:20%;top:6%;width:60%;height:65%', odd ? -1.2 : 1.2) + note(a, `left:8%;right:8%;top:${a.r > .9 ? 70 : 75}%`), 1];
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
                const words = page.querySelector('.sk-ujar q');
                if (words) fit(words, page.clientHeight * .14);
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
        /** Satu Polaroid besar: gambar, atau ucapan yang ditulis di atasnya. */
        piece(item) {
            const el = document.createElement('article');
            if (item.wish) {
                el.className = 'sk-besar sk-surat sk-hand';
                el.innerHTML = `${tape}<blockquote>${esc(item.wish)}</blockquote><p>${esc(item.name)}</p>`;
            } else {
                // Lebar dan tinggi gambar mengikut bentuk asalnya, dalam unit --u.
                const h = Math.min(says(item) ? 32 : 38, 47 / item.r);
                el.className = 'sk-besar';
                el.style.cssText = `--h:calc(${h} * var(--u));--w:calc(${h * item.r} * var(--u))`;
                el.innerHTML = `${tape}${tag(item)}<div>${image(item)}</div><footer>${foot(item, 'sk-hand')}</footer>`;
            }
            return el;
        },
        show([item], back) {
            const old = this.hero;
            const el = this.piece(item);
            if (! item.wish) this.hang(item);
            stage.append(el);
            if (item.wish) fit(el.querySelector('blockquote'), innerHeight * .5);
            trim(el, .14);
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

    /* ---------- 5. Roll filem ---------- */
    const filem = {
        open() {
            const reel = '<svg viewBox="0 0 100 100"><path fill-rule="evenodd" d="M50 2a48 48 0 100 96 48 48 0 000-96zM50 42a8 8 0 110 16 8 8 0 010-16zM50 11a12 12 0 110 24 12 12 0 010-24zM87 38a12 12 0 11-7.4 23A12 12 0 0187 38zM73 75a12 12 0 11-19 14 12 12 0 0119-14zM27 75a12 12 0 1119 14 12 12 0 01-19-14zM13 38a12 12 0 117.4 23A12 12 0 0113 38z"/></svg>';
            stage.innerHTML = `<div class="sk-wayang">${reel}${reel}</div><div class="sk-rol"></div>`;
            this.now = null;
        },
        frame(item) {
            const el = document.createElement('article');
            el.className = `sk-bingkai ${item.wish ? 'sk-tajuk-filem' : ''}`;
            el.dataset.id = item.id;
            el.style.setProperty('--r', item.wish ? 1.5 : Math.max(.7, Math.min(1.6, item.r)));
            el.innerHTML = item.wish ? `<div><blockquote>${esc(item.wish)}</blockquote><p>${esc(item.name)}</p></div>` : `<div>${small(item)}</div>`;
            return el;
        },
        blank() {
            const el = document.createElement('article');
            el.className = 'sk-bingkai';
            el.style.setProperty('--r', 1.3);
            el.innerHTML = '<div></div>';
            return el;
        },
        /** Jarak yang meletakkan satu bingkai di tengah skrin. */
        shift: (el) => innerWidth / 2 - el.offsetLeft - el.offsetWidth / 2,
        center() {
            if (! this.now?.isConnected) return;
            this.moving?.cancel();
            stage.querySelector('.sk-rol').style.transform = `translateX(${this.shift(this.now)}px)`;
        },
        drop(has) {
            stage.querySelectorAll('.sk-bingkai:not(.sk-tajuk-filem)').forEach((el) => el === this.now || ! el.dataset.id || has(Number(el.dataset.id)) || has(el.dataset.id) || el.remove());
            this.center();
        },
        show(list, back) {
            const [item] = list;
            const roll = stage.querySelector('.sk-rol');
            const old = this.now;
            const from = old && old.getBoundingClientRect();
            const frames = [...roll.children];
            const at = frames.indexOf(old);
            const has = (el) => el.dataset.id === String(item.id);
            // Yang sudah lalu di kiri, yang sekarang di tengah, dan yang akan datang di kanan.
            const left = frames.slice(0, back ? Math.max(0, at) : at + 1).filter((el) => ! has(el)).slice(-3);
            const spare = new Map(frames.filter((el) => ! left.includes(el)).map((el) => [el.dataset.id, el]));
            const take = (each) => spare.get(String(each.id)) ?? this.frame(each);
            const now = take(item);
            const right = list.slice(1, 5).map(take);
            // Filem yang baru dipasang belum ada apa-apa di kiri. Majlis yang baru bermula mendapat bingkai kosong.
            if (! old) left.push(...list.slice(5).slice(-2).map(take));
            while (left.length < 2) left.unshift(this.blank());
            while (right.length < 3) right.push(this.blank());
            roll.replaceChildren(...left, now, ...right);
            roll.querySelectorAll('.sk-tengah').forEach((el) => { el.classList.remove('sk-tengah'); el.querySelectorAll('footer, .sk-tag').forEach((each) => each.remove()); });
            now.classList.add('sk-tengah');
            if (item.wish) fit(now.querySelector('blockquote'), now.clientHeight * .5);
            else {
                now.querySelector('img').src = item.url;
                now.insertAdjacentHTML('beforeend', tag(item));
                if (foot(item)) now.firstElementChild.insertAdjacentHTML('beforeend', `<footer>${foot(item)}</footer>`);
                trim(now, .11);
            }
            this.now = now;
            this.moving?.cancel();
            const to = this.shift(now);
            roll.style.transform = `translateX(${to}px)`;
            if (old) {
                // Filem ditarik dari tempat bingkai lama berada, supaya tiada lompatan apabila gambar baharu diselit.
                const start = old.isConnected ? from.left + from.width / 2 - old.offsetLeft - old.offsetWidth / 2 : to + (back ? -1 : 1) * innerWidth * .6;
                this.moving = go(roll, [{ transform: `translateX(${start}px)` }, { transform: `translateX(${to}px)` }], 1400, { easing: 'cubic-bezier(.65,0,.25,1)', fill: 'none' });
                after(this.moving, () => {});
            }
            return 1;
        },
    };

    /* ---------- 6. Taman bunga ---------- */
    const COLORS = [['#fff', '#f4c95d'], ['#f7b7c8', '#c9476b'], ['#c9a7e8', '#7b4fa8'], ['#ffd9a8', '#d9773f'], ['#e58aa5', '#8f2f51']];
    /** Karangan bunga di sekeliling bujur. Dua sudut lebih lebat, dan daun mengisi yang lain. */
    const wreath = (w, h, few = false) => {
        const count = few ? 14 : 44;
        const [petal, big] = [[0, 72, 144, 216, 288], few ? .6 : 1];
        let [leaves, blooms] = ['', ''];
        for (let i = 0; i < count; i++) {
            const at = i / count * Math.PI * 2;
            const thick = Math.max(0, Math.cos(at - 2.45)) ** 3 + Math.max(0, Math.cos(at + .75)) ** 3; // Kiri bawah dan kanan atas
            const out = 1 + (i * 7 % 5 - 2) * .012;
            const [x, y] = [Math.cos(at) * w / 2 * out, Math.sin(at) * h / 2 * out];
            const turn = at * 180 / Math.PI;
            const wait = (i * 13 % count) * (few ? 20 : 18);
            leaves += [-38, 40, 100].slice(0, few ? 2 : 3).map((lean, k) => `<path style="animation-delay:${wait}ms" fill="${['#5f8a5b', '#7fa873', '#3f6b4c'][(i + k) % 3]}" transform="translate(${x.toFixed(2)} ${y.toFixed(2)}) rotate(${(turn + lean + i * 17 % 20).toFixed(0)}) scale(${((1.5 + thick * 1.1) * big).toFixed(2)})" d="M0 0Q1.3 -.8 2.6 0Q1.3 .8 0 0z"/>`).join('');
            if (i % 3 && thick < .3) continue;
            const [fill, heart] = COLORS[(i * 3 + (i >> 2)) % COLORS.length];
            const size = (1 + thick * 1.5 + i * 5 % 3 * .22) * big;
            blooms += `<g transform="translate(${x.toFixed(2)} ${y.toFixed(2)}) rotate(${i * 47 % 72}) scale(${size.toFixed(2)})"><g style="animation-delay:${wait + 150}ms">${petal.map((deg) => `<ellipse cx="0" cy="-.72" rx=".56" ry=".78" transform="rotate(${deg})" fill="${fill}" stroke="${heart}" stroke-opacity=".28" stroke-width=".06"/>`).join('')}<circle r=".38" fill="${heart}"/><circle r=".17" fill="#fff" fill-opacity=".55"/></g></g>`;
        }
        return `<svg class="sk-karangan" style="width:calc(${w} * var(--u));height:calc(${h} * var(--u))" viewBox="${-w / 2} ${-h / 2} ${w} ${h}" aria-hidden="true"><g class="sk-dedaun">${leaves}</g>${blooms}</svg>`;
    };
    const taman = {
        open() {
            const petals = Array.from({ length: 18 }, (_, i) => `<i class="sk-kelopak" style="left:${(i * 41) % 100}%;scale:${.6 + i % 5 * .18};animation-duration:${14 + i * 5 % 11}s;animation-delay:${-i * 2.3}s"></i>`).join('');
            stage.innerHTML = `<div class="sk-laman"></div>${petals}<div class="sk-loket sk-l1" hidden></div><div class="sk-loket sk-l2" hidden></div>`;
            this.hero = null;
        },
        drop(has) {
            stage.querySelectorAll('.sk-loket').forEach((el) => { if (el.dataset.id && ! has(Number(el.dataset.id)) && ! has(el.dataset.id)) el.hidden = true; });
        },
        show(list, back) {
            const [item] = list;
            const old = this.hero;
            const el = document.createElement('article');
            const [w, h] = item.wish ? [60, 42] : wide(item) ? [Math.min(56, 38 * item.r), Math.min(38, 56 / item.r)] : [Math.max(30, 41 * Math.min(.95, item.r)), 41];
            el.className = `sk-bunga ${item.wish ? 'sk-ayat' : ''}`;
            el.style.cssText = `--w:calc(${w} * var(--u));--h:calc(${h} * var(--u))`;
            el.innerHTML = `<div class="sk-bujur">${item.wish ? `<blockquote>${esc(item.wish)}</blockquote><p>${esc(item.name)}</p>` : image(item)}</div>${wreath(w, h)}${tag(item)}${says(item) ? `<p class="sk-reben sk-ujar">${said(item)}</p>` : ! item.wish && view.cap() && item.name ? `<p class="sk-reben">${esc(item.name)}${item.table ? `<small>${esc(item.table)}</small>` : ''}</p>` : ''}`;
            stage.append(el);
            if (item.wish) fit(el.querySelector('blockquote'), el.clientHeight * .52);
            trim(el, .1);
            this.hero = el;
            // Bunga lama menguncup, kemudian bunga baharu mekar dan gambar terbuka dari tengah.
            const wait = old && view.move() ? 450 : 0;
            el.style.setProperty('--tunggu', `${wait}ms`);
            go(el.firstElementChild, [{ clipPath: 'ellipse(0% 0% at 50% 50%)' }, { clipPath: 'ellipse(50% 50% at 50% 50%)' }], 1300, { delay: wait });
            if (old) after(go(old, [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: `scale(.82) rotate(${back ? 5 : -5}deg)` }], 800, { easing: 'ease-in' }), () => old.remove());
            // Dua loket kecil menunjukkan gambar yang akan datang.
            const next = list.slice(1).filter((each) => ! each.wish);
            stage.querySelectorAll('.sk-loket').forEach((spot, i) => {
                const each = next[i];
                spot.hidden = ! each;
                if (! each || spot.dataset.id === String(each.id)) return;
                spot.dataset.id = each.id;
                spot.innerHTML = `<div class="sk-bujur">${small(each)}</div>${wreath(12, 15, true)}`;
                go(spot, [{ opacity: 0, transform: 'scale(.8)' }, { opacity: 1, transform: 'none' }], 1100, { delay: wait });
            });
            return 1;
        },
    };

    /* ---------- 7. Langit malam ---------- */
    const langit = {
        ...lampu,
        slots: 5, // Dua lapis tanglung kecil, lima setiap lapis
        open(list) {
            const stars = Array.from({ length: 90 }, (_, i) => `<circle cx="${(i * 61.8) % 100}" cy="${(i * 37.7) % 46}" r="${(.06 + i * 7 % 5 * .035).toFixed(3)}" style="animation-delay:${-(i * 1.7 % 6).toFixed(1)}s"/>`).join('');
            const small = Array.from({ length: 10 }, (_, i) => `<div class="sk-tanglung sk-kecil ${i % 2 ? '' : 'sk-kiri'}" data-slot="${i}" style="left:${[3, 84, 22, 66, 12, 92, 30, 76, 17, 58][i]}%;--s:${[1, .85, .7, .75, .6, .7, .55, .95, .9, .6][i]};animation-duration:${[46, 52, 64, 60, 70, 66, 76, 50, 48, 72][i]}s;animation-delay:${-i * 13.7 - 9}s" hidden></div>`).join('');
            stage.innerHTML = `<div class="sk-langit"><svg class="sk-bintang" viewBox="0 0 100 56" preserveAspectRatio="xMidYMin slice">${stars}</svg><i class="sk-bulan"></i></div>${small}<svg class="sk-bukit" viewBox="0 0 1000 200" preserveAspectRatio="none"><path d="M0 200V92Q120 28 250 84T520 70T780 60T1000 96V200z"/><path d="M0 200V140Q160 90 330 132T680 118T1000 138V200z"/></svg>`;
            this.fillUp(list);
        },
        fix(spot, item) {
            spot.hidden = false;
            spot.innerHTML = `<div>${small(item)}</div><i></i>`;
        },
        repeat: undefined,
        show([item], back) {
            const old = this.hero;
            const el = document.createElement('article');
            el.className = `sk-tanglung sk-agung ${item.wish ? 'sk-pesan' : ''}`;
            if (item.wish) el.innerHTML = `<div><blockquote>${esc(item.wish)}</blockquote><p>${esc(item.name)}</p></div><i></i>`;
            else {
                const h = Math.min(says(item) ? 28 : 34, 48 / item.r);
                el.style.cssText = `--h:calc(${h} * var(--u));--w:calc(${h * item.r} * var(--u))`;
                el.innerHTML = `${tag(item)}<div>${image(item)}</div><footer>${foot(item)}</footer><i></i>`;
                this.hang(item);
            }
            stage.append(el);
            if (item.wish) fit(el.querySelector('blockquote'), innerHeight * .42);
            trim(el, .13);
            this.hero = el;
            const at = 'translate(-50%, -50%)';
            const [low, high] = back ? [-1, 1] : [1, -1];
            // Tanglung naik dari bukit, dan yang lama terus naik sehingga hilang di langit.
            go(el, [{ transform: `${at} translate(-4vw, ${low * 105}vh) rotate(-4deg) scale(.7)` }, { transform: `${at} translate(1.5vw, ${low * 22}vh) rotate(2.5deg) scale(.94)`, offset: .6 }, { transform: at }], 2300, { easing: 'cubic-bezier(.25,.6,.3,1)' });
            if (old) after(go(old, [{ transform: at, opacity: 1 }, { transform: `${at} translate(7vw, ${high * 60}vh) rotate(4deg) scale(.55)`, opacity: 1, offset: .7 }, { transform: `${at} translate(9vw, ${high * 105}vh) rotate(2deg) scale(.4)`, opacity: .4 }], 2000, { easing: 'cubic-bezier(.5,0,.6,1)' }), () => old.remove());
            return 1;
        },
    };

    /* ---------- 8. Bunga api ---------- */
    const mercun = {
        ...dinding,
        slots: 5, // Satu baris sepuluh keping di bawah, supaya langit kosong untuk bunga api
        open(list) {
            const row = Array.from({ length: 10 }, (_, i) => `<div class="sk-keping" data-slot="${i}" style="rotate:${[-2.2, 1.4, -.8, 2.3, -1.6][i % 5]}deg;translate:0 ${[0, 1.1, -.5, .8, .2][i * 3 % 5]}vh"><i></i><div></div><p class="sk-hand"></p></div>`).join('');
            // Bandar di kaki langit: menara yang tingginya berbeza, dengan tingkap yang bercahaya.
            const towers = Array.from({ length: 34 }, (_, i) => [i * 30, 60 + (i * 53 % 97) + (i % 9 === 4 ? 60 : 0), 24 + i * 7 % 9]);
            const city = towers.map(([x, h, w]) => `<path d="M${x} 240V${240 - h}h${w}V240z"/>`).join('');
            const lights = towers.flatMap(([x, h, w], i) => Array.from({ length: Math.floor(h / 13) }, (_, k) => (i * 7 + k * 5) % 3 ? `<rect x="${x + 4 + (i + k) % 2 * (w - 13)}" y="${248 - h + k * 13}" width="4" height="4"/>` : '')).join('');
            stage.innerHTML = `<div class="sk-malam"><svg class="sk-kota" viewBox="0 0 1000 240" preserveAspectRatio="xMidYMax slice" aria-hidden="true">${city}<g>${lights}</g></svg></div><canvas class="sk-kilau"></canvas><div class="sk-tali sk-baris-bawah">${`<div class="sk-deret">${row}</div>`.repeat(3)}</div>`;
            this.sky = fireworks(stage.querySelector('canvas'), view);
            this.fillUp(list);
        },
        show([item], back) {
            const old = this.hero;
            const el = this.piece(item);
            if (! item.wish) this.hang(item);
            stage.append(el);
            if (item.wish) fit(el.querySelector('blockquote'), innerHeight * .46);
            trim(el, .14);
            this.hero = el;
            this.tilt = this.tilt === 1.4 ? -1.4 : 1.4;
            el.dataset.turn = this.tilt;
            const [at, side] = ['translate(-50%, -50%)', back ? -1 : 1];
            // Polaroid dilancarkan dari bawah seperti roket, dan bunga api meletup di kiri dan kanannya sebaik ia tiba.
            go(el, [{ transform: `${at} translate(${-6 * side}vw, 105vh) rotate(${-9 * side}deg) scale(.72)` }, { transform: `${at} translate(0, -3vh) rotate(${1.5 * this.tilt}deg) scale(1.03)`, offset: .72 }, { transform: `${at} rotate(${this.tilt}deg)` }], 1500, { easing: 'cubic-bezier(.2,.7,.25,1)' });
            this.sky.greet(item.fresh);
            if (old) after(go(old, [{ transform: `${at} rotate(${old.dataset.turn}deg)`, opacity: 1 }, { transform: `${at} translate(${8 * side}vw, -46vh) rotate(${8 * side}deg) scale(.5)`, opacity: 0 }], 900, { easing: 'cubic-bezier(.5,0,.7,.4)' }), () => old.remove());
            return 1;
        },
    };

    /* ---------- 9. Lampu stadium ---------- */
    const sukan = {
        ...dinding,
        slots: 2, // Empat keping di tepi: dua di kiri dan dua di kanan
        open(list) {
            const lamps = `<svg viewBox="0 0 120 60" aria-hidden="true"><path d="M0 0h120v60H0z"/>${Array.from({ length: 18 }, (_, i) => `<circle cx="${11 + i % 6 * 19.6}" cy="${11 + Math.floor(i / 6) * 19}" r="7"/>`).join('')}</svg>`;
            // Lorong trek menumpu ke satu titik di kaki langit, dengan nombor lorong di garisan mula.
            const lanes = Array.from({ length: 9 }, (_, i) => `<path d="M${500 + (i - 4) * 26} 0L${500 + (i - 4) * 230} 300"/>`).join('');
            const numbers = Array.from({ length: 8 }, (_, i) => `<text x="${500 + (i - 3.5) * 176}" y="236">${i + 1}</text>`).join('');
            stage.innerHTML = `<div class="sk-arena"><div class="sk-penonton"></div><svg class="sk-trek" viewBox="0 0 1000 300" preserveAspectRatio="none" aria-hidden="true"><path class="sk-tanah" d="M396 0H604L1420 300H-420z"/><g>${lanes}</g></svg><svg class="sk-nombor" viewBox="0 0 1000 300" preserveAspectRatio="none" aria-hidden="true">${numbers}</svg></div>`
                + `<div class="sk-sorot">${'<i></i>'.repeat(4)}</div><div class="sk-menara sk-kiri">${lamps}</div><div class="sk-menara sk-kanan">${lamps}</div><canvas class="sk-kilau"></canvas>`
                + Array.from({ length: 4 }, (_, i) => `<div class="sk-keping sk-tepi-${i + 1}" data-slot="${i}">${tape}<div></div><p class="sk-hand"></p></div>`).join('');
            this.sky = stadium(stage.querySelector('canvas'), view);
            this.fillUp(list);
        },
        show([item], back) {
            const old = this.hero;
            const el = this.piece(item);
            if (! item.wish) this.hang(item);
            stage.append(el);
            if (item.wish) fit(el.querySelector('blockquote'), innerHeight * .5);
            trim(el, .14);
            this.hero = el;
            this.tilt = this.tilt === 1.8 ? -1.8 : 1.8;
            el.dataset.turn = this.tilt;
            const [at, side] = ['translate(-50%, -50%)', back ? -1 : 1];
            // Berpusing masuk dari jauh di hujung trek, kemudian mendarat di hadapan.
            go(el, [{ transform: `${at} translate(0, 4vh) rotate(${-14 * side}deg) scale(.05)`, opacity: 0 }, { transform: `${at} translate(0, 2vh) rotate(${-8 * side}deg) scale(.5)`, opacity: 1, offset: .35 }, { transform: `${at} rotate(${1.6 * this.tilt}deg) scale(1.05)`, opacity: 1, offset: .75 }, { transform: `${at} rotate(${this.tilt}deg)`, opacity: 1 }], 1150, { easing: 'cubic-bezier(.3,.6,.3,1)', delay: old && view.move() ? 250 : 0 });
            this.sky.greet(item.fresh);
            if (old) after(go(old, [{ transform: `${at} rotate(${old.dataset.turn}deg)`, opacity: 1 }, { transform: `${at} translate(${-72 * side}vw, 6vh) rotate(${-16 * side}deg)`, opacity: 1 }], 750, { easing: 'cubic-bezier(.6,0,.9,.5)' }), () => old.remove());
            return 1;
        },
    };

    return { lampu, songket, album, dinding, filem, taman, langit, mercun, sukan };
}

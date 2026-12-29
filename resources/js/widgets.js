import { calm } from './motion';

const FILM = 15;

/** Pilihan kamera dan majlis diingati sepanjang lawatan, supaya sama di katalog, halaman kad dan tempahan. */
const recall = (key) => {
    try { return sessionStorage.getItem(key) || ''; } catch { return ''; }
};
const keep = (key, value) => {
    try { sessionStorage.setItem(key, value); } catch { /* Storan disekat: pilihan kekal di halaman ini sahaja. */ }
};
const basket = {
    get plan() { return recall('kamera'); },
    set plan(plan) { keep('kamera', plan); },
    get event() { return recall('majlis'); },
    set event(event) { keep('majlis', event); },
};

/** Hero: [langkah, tempoh ms] untuk satu jenis majlis. Jumlahnya sama dengan animasi "maju" dalam CSS. */
const TIMELINE = [[0, 700], [1, 1700], [2, 900], [3, 1200], [4, 300], [5, 3600]];

/** Imbas, tangkap, cetak. Kemudian bertukar kepada jenis majlis seterusnya. */
export const stage = (total) => ({
    at: 0, step: 5, shape: 'petal', playing: false, ready: false, visible: true, timer: null, beat: 0,
    init() {
        this.dress(0);
        if (calm()) return;
        this.ready = this.playing = true;
        new IntersectionObserver(([entry]) => {
            this.visible = entry.isIntersecting;
            this.run();
        }).observe(this.$el);
    },
    /** Pakaikan warna, bentuk taburan dan gambar untuk majlis ini, dan muatkan gambar majlis berikutnya. */
    dress(index) {
        const tab = this.$root.querySelectorAll('.tabs button')[index];
        const { accent, soft, shape } = tab.dataset;
        tab.parentElement.scrollTo({ left: tab.offsetLeft - 20, behavior: calm() ? 'auto' : 'smooth' });
        this.at = index;
        this.shape = shape;
        document.documentElement.style.setProperty('--accent', accent);
        document.documentElement.style.setProperty('--soft', soft);
        [index, (index + 1) % total].forEach((n) => this.$root.querySelectorAll('.stage-arch, .stage-side, .stage-shot, .stage-cam').forEach((layer) => {
            const image = layer.querySelectorAll('img')[n];
            if (image.dataset.src) image.src = image.dataset.src;
            delete image.dataset.src;
        }));
    },
    run() {
        clearTimeout(this.timer);
        const moving = this.playing && this.visible;
        this.$root.dataset.lari = moving && this.beat === 0 ? 'ya' : moving ? this.$root.dataset.lari : '';
        if (! moving) return;
        const [step, ms] = TIMELINE[this.beat];
        this.step = step;
        this.timer = setTimeout(() => {
            this.beat = (this.beat + 1) % TIMELINE.length;
            if (this.beat === 0) this.dress((this.at + 1) % total);
            this.run();
        }, ms);
    },
    choose(index) {
        this.dress(index);
        this.beat = 0;
        this.step = 5;
        this.run();
    },
    toggle() {
        this.playing = ! this.playing;
        this.run();
    },
});

/**
 * Gambar yang terperangkap dalam telefon tetamu masuk dari tepi skrin, kemudian berkumpul menjadi album.
 * --q: seksyen mula masuk skrin. --p: telefon berselerak (0) kepada album tersusun (1).
 */
export const gather = () => ({
    init() {
        if (calm()) return;
        const { stage, grid, after } = this.$refs;
        this.$el.classList.add('drift');
        const cells = [...grid.children];
        const now = {};
        let frame = 0;
        const clamp = (v) => Math.min(1, Math.max(0, v));
        const measure = () => {
            const wide = matchMedia('(min-width: 1024px)').matches;
            const from = grid.getBoundingClientRect(), to = stage.getBoundingClientRect();
            cells.forEach((cell) => {
                const at = cell.dataset.at.split(',').map(Number);
                const [x, y] = wide ? at : at.slice(2);
                const dx = to.width * x / 100 - (from.left - to.left + cell.offsetLeft + cell.offsetWidth / 2);
                const dy = to.height * y / 100 - (from.top - to.top + cell.offsetTop + cell.offsetHeight / 2);
                cell.style.cssText += `;--dx:${dx.toFixed(1)}px;--dy:${dy.toFixed(1)}px;--side:${x < 50 ? -1 : 1}`;
            });
            wake();
        };
        const tick = () => {
            const top = after.getBoundingClientRect().top / innerHeight;
            const goals = { p: clamp((1.02 - top) / 0.55), q: clamp((1.15 - this.$el.getBoundingClientRect().top / innerHeight) / 0.95) };
            let busy = false;
            for (const [key, goal] of Object.entries(goals)) {
                const value = now[key] ?? goal;
                now[key] = Math.abs(goal - value) < 0.002 ? goal : value + (goal - value) * 0.13;
                busy ||= now[key] !== goal;
                grid.parentElement.style.setProperty(`--${key}`, now[key].toFixed(4));
            }
            frame = busy ? requestAnimationFrame(tick) : 0;
        };
        const wake = () => { frame ||= requestAnimationFrame(tick); };
        addEventListener('scroll', wake, { passive: true });
        new ResizeObserver(measure).observe(stage);
    },
});

/** Benang emas yang melilit dari tepi skrin ke medal 1, 2 dan 3, dan dilukis mengikut skrol. */
export const thread = () => ({
    init() {
        const { svg, shade, line, glint } = this.$refs;
        const medals = [...this.$el.querySelectorAll('[data-medal]')];
        const still = calm();
        let value = still ? 1 : 0, frame = 0, stops = [];
        const spot = (medal) => {
            let x = 0, y = 0; // left:50% dan translate -50% menjadikan titik ini pusat medal
            for (let node = medal; node && node !== this.$el; node = node.offsetParent) [x, y] = [x + node.offsetLeft, y + node.offsetTop];
            return [x, y];
        };
        const draw = () => {
            const width = this.$el.clientWidth;
            const points = medals.map(spot);
            const tall = points[1][1] - points[0][1] > 40;
            const first = points[0], last = points[2];
            const all = tall ? [[width / 2, first[1] - 60], ...points] : [[-20, first[1] - 40], ...points, [width + 20, last[1] - 40]];
            const drop = tall ? 0 : (points[1][0] - points[0][0]) * 0.27;
            const d = all.map(([x, y], i) => {
                if (! i) return `M${x} ${y}`;
                const [a, b] = all[i - 1];
                if (tall && i > 1) {
                    const side = i % 2 ? width * 1.15 : width * -0.15;

                    return `C${side} ${b} ${side} ${y} ${x} ${y}`;
                }

                return `C${a + (x - a) * 0.3} ${b + drop * 1.33} ${x - (x - a) * 0.3} ${y + drop * 1.33} ${x} ${y}`;
            }).join('');
            [shade, line, glint].forEach((path) => path.setAttribute('d', d));
            const total = line.getTotalLength();
            stops = all.map((_, i) => i / (all.length - 1)).slice(1, 4);
            svg.style.setProperty('--long', total);
            show();
        };
        const show = () => {
            svg.style.setProperty('--draw', value.toFixed(4));
            medals.forEach((medal, i) => { medal.dataset.on = value >= stops[i] - 0.02; });
        };
        const goal = () => {
            const list = medals[0].closest('ol').getBoundingClientRect();
            const span = list.height > innerHeight * 1.4 ? list.height : innerHeight * 0.55;

            return Math.min(1, Math.max(0, (innerHeight * 0.86 - list.top) / span));
        };
        const tick = () => {
            const aim = goal();
            value = Math.abs(aim - value) < 0.002 ? aim : value + (aim - value) * 0.08;
            show();
            frame = value === aim ? 0 : requestAnimationFrame(tick);
        };
        new ResizeObserver(draw).observe(this.$el);
        if (! still) addEventListener('scroll', () => { frame ||= requestAnimationFrame(tick); }, { passive: true });
    },
});

export const counter = () => ({
    left: FILM,
    shoot() {
        this.left = this.left ? this.left - 1 : FILM;
    },
});

/** Menu atas: lutsinar di puncak laman, dengan dropdown yang dibuka melalui klik, papan kekunci atau tetikus yang singgah. */
export const navbar = () => ({
    open: false, solid: false, here: '', panel: '', timer: 0, since: 0,
    init() {
        const check = () => { this.solid = scrollY > 12; };
        addEventListener('scroll', check, { passive: true });
        check();
        const watcher = new IntersectionObserver((entries) => entries.forEach(({ isIntersecting, target }) => {
            if (isIntersecting) this.here = target.id;
            else if (this.here === target.id) this.here = '';
        }), { rootMargin: '-45% 0px -54% 0px' });
        document.querySelectorAll('#card, #features, #pricing').forEach((section) => watcher.observe(section));
    },
    toggle(name) {
        clearTimeout(this.timer);
        // Tetikus sudah membukanya sebentar tadi, jadi klik yang sama tidak menutupnya semula.
        if (this.panel === name && Date.now() - this.since < 400) return;
        this.panel = this.panel === name ? '' : name;
    },
    hover(event, name) {
        if (event.pointerType !== 'mouse') return;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => {
            if (this.panel !== name) this.since = Date.now();
            this.panel = name;
        }, this.panel ? 0 : 90);
    },
    leave(event) {
        if (event.pointerType !== 'mouse') return;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => { this.panel = ''; }, 260);
    },
    escape() {
        const button = [...this.$root.querySelectorAll('[aria-expanded="true"]')].reverse().find((b) => b.offsetWidth);
        this.shut();
        button?.focus();
    },
    shut() {
        clearTimeout(this.timer);
        this.panel = '';
        this.open = false;
    },
});

/** Kad digital contoh: pintu kad dibuka oleh pelawat, atau sendiri selepas kad berada di skrin seketika. */
/** looks: majlis dalam menu => kedudukan sampel yang sesuai, supaya pilihan di katalog dibawa ke sini. */
export const kad = (cards, looks = {}) => ({
    cards, at: looks[basket.event] ?? 0, design: cards[0].design, open: false, wishes: [], draft: '',
    left: { days: 0, hours: 0, minutes: 0, seconds: 0 },
    get card() {
        return this.cards[this.at];
    },
    init() {
        this.count();
        if (calm()) return void (this.open = true);
        let wait = 0, clock = 0;
        new IntersectionObserver(([entry]) => {
            clearTimeout(wait);
            clearInterval(clock);
            if (! entry.isIntersecting) return;
            clock = setInterval(() => this.count(), 1000);
            wait = setTimeout(() => { if (! this.touched) this.unseal(); }, 2600);
        }, { threshold: 0.55 }).observe(this.$refs.phone);
    },
    count() {
        const s = Math.max(0, Math.floor((new Date(this.card.at) - Date.now()) / 1000));
        this.left = { days: Math.floor(s / 86400), hours: Math.floor(s / 3600) % 24, minutes: Math.floor(s / 60) % 60, seconds: s % 60 };
    },
    unseal() {
        this.touched = true;
        this.open = true;
    },
    /** Tutup kad, tukar isinya, kemudian buka semula. */
    change(swap) {
        this.touched = true;
        clearTimeout(this.timer);
        const wait = calm() || ! this.open ? 0 : 750;
        this.open = false;
        this.timer = setTimeout(() => {
            swap();
            this.count();
            this.$refs.paper.scrollTop = 0;
            this.timer = setTimeout(() => { this.open = true; }, calm() ? 0 : 650);
        }, wait);
    },
    show(at) {
        this.change(() => { this.at = at; this.design = this.card.design; });
    },
    dress(design) {
        this.change(() => { this.design = design; });
    },
    jump(part) {
        const { paper } = this.$refs;
        paper.scrollTo({ top: paper.querySelector(`[data-part=${part}]`).offsetTop, behavior: calm() ? 'auto' : 'smooth' });
    },
    wish() {
        const text = this.draft.trim();
        if (text) this.wishes = [text, ...this.wishes].slice(0, 3);
        this.draft = '';
    },
});

export const rsvp = () => ({
    coming: true, guests: 2, sent: false,
    answer(coming) {
        this.coming = coming;
        this.sent = false;
    },
    change(by) {
        this.guests = Math.min(10, Math.max(1, this.guests + by));
        this.sent = false;
    },
});

/** Kad turun sendiri: tunggu sehingga nama dan tarikh pada muka depan siap muncul (ms), kemudian bergerak pada kelajuan membaca (rem sesaat). */
const DRIFT = { wait: 5500, pace: 2.6 };

/** Kad sebenar yang dibuka tetamu. Lagu bermula semasa mereka menekan "Buka kad", kerana pelayar menghalang bunyi sebelum itu. */
export const jemputan = (card, straight) => ({
    card, open: straight, playing: false, begun: false, halt: null, left: { days: 0, hours: 0, minutes: 0, seconds: 0 },
    init() {
        this.count();
        if (card.at && ! this.begun) setInterval(() => this.count(), 1000);
        if (straight && location.hash === '#rsvp') this.$nextTick(() => this.jump('rsvp', true));
        document.addEventListener('visibilitychange', () => {
            const { song } = this.$refs;
            if (song && this.playing) document.hidden ? song.pause() : song.play().catch(() => {});
        });
    },
    count() {
        const ms = new Date(card.at) - Date.now();
        const s = Math.max(0, Math.floor(ms / 1000));
        this.begun = ms <= 0;
        this.left = { days: Math.floor(s / 86400), hours: Math.floor(s / 3600) % 24, minutes: Math.floor(s / 60) % 60, seconds: s % 60 };
    },
    unseal() {
        this.open = true;
        this.$nextTick(() => this.$refs.paper.focus({ preventScroll: true }));
        if (this.$refs.song) this.toggle();
        this.drift();
    },
    /** Kad turun perlahan-lahan sampai ke hujung. Sebarang sentuhan, roda tetikus atau kekunci pada kad menghentikannya; lagu diteruskan. */
    drift() {
        if (calm()) return;
        const { paper } = this.$refs, stop = new AbortController(), { signal } = stop;
        const pace = DRIFT.pace * parseFloat(getComputedStyle(document.documentElement).fontSize) / 1000;
        let at = 0, last = 0, begin = 0;
        this.halt = () => stop.abort();
        ['pointerdown', 'touchstart', 'wheel', 'keydown'].forEach((type) => paper.addEventListener(type, this.halt, { passive: true, signal }));
        const step = (now) => {
            if (signal.aborted) return;
            begin ||= now;
            // Kedudukan yang berubah sendiri bermaksud tetamu atau pembaca skrin sudah menggerakkannya.
            if (Math.abs(paper.scrollTop - at) > 2) return void this.halt();
            // Tab yang disorok tidak menerima bingkai, jadi jeda yang panjang tidak dikira sebagai jarak.
            const gone = Math.min(now - last, 50);
            last = now;
            // Laju bertambah sedikit demi sedikit dalam dua saat pertama.
            at = Math.min(at + pace * gone * Math.min(1, (now - begin) / 2000), paper.scrollHeight - paper.clientHeight);
            paper.scrollTop = at;
            if (at >= paper.scrollHeight - paper.clientHeight) return void this.halt();
            requestAnimationFrame(step);
        };
        const timer = setTimeout(() => requestAnimationFrame(step), DRIFT.wait);
        signal.addEventListener('abort', () => clearTimeout(timer));
    },
    toggle() {
        this.playing = ! this.playing;
        if (this.playing) this.$refs.song.play().catch(() => { this.playing = false; });
        else this.$refs.song.pause();
    },
    jump(part, now = false) {
        this.halt?.();
        const { paper } = this.$refs;
        paper.scrollTo({ top: paper.querySelector(`[data-part=${part}]`).offsetTop, behavior: now || calm() ? 'auto' : 'smooth' });
    },
});

/** RSVP satu keluarga: setiap orang dinamakan dan ditanda hadir atau tidak. */
export const keluarga = (people, max, reply, done) => ({
    reply, done, max, key: people.length, people: people.map((person, key) => ({ ...person, key })),
    add() {
        this.people.push({ name: '', coming: true, key: this.key++ });
        this.$nextTick(() => [...this.$root.querySelectorAll('.kad-orang input[type=text]')].at(-1).focus());
    },
});

/** Editor kad: setiap perubahan disimpan sendiri, kemudian kad sebenar dimuat semula di sebelahnya. */
export const sunting = ({ programme, gift, photo, gift_qr, card, fixed, ...text }) => ({
    form: null, frame: null, kept: {}, card, fixed, gift, has: { photo, gift_qr }, heard: '', state: '', note: '', timer: 0, busy: false, again: false, key: programme.length,
    programme: programme.map((row, key) => ({ ...row, key })),
    init() {
        // Disimpan di sini, kerana butang dalam baris aturcara yang dibuang tidak lagi mengenal $refs.
        Object.assign(this, { form: this.$refs.form, frame: this.$refs.card });
        const part = document.getElementById(location.hash.slice(1) || 'design');
        // Pada skrin lebar semua bahagian muat serentak, jadi membuka satu tidak menutup yang lain.
        if (matchMedia('(min-width: 1400px)').matches) {
            this.form.querySelectorAll('.d-ac').forEach((each) => { each.removeAttribute('name'); each.open = true; });
        }
        if (part?.matches('details')) part.open = true;
        // Selepas baris aturcara dilukis, simpan keadaan asal untuk mengenal medan yang diubah di sini.
        this.$nextTick(() => { this.kept = this.fields(); });
        addEventListener('beforeunload', (event) => { if (this.timer || this.busy || this.state === 'salah') event.preventDefault(); });
    },
    /** Nilai setiap medan. Baris aturcara dikira sebagai satu medan, dan fail dihantar berasingan. */
    fields() {
        const fields = {};
        for (const [name, value] of new FormData(this.form)) if (typeof value === 'string') (fields[name.split('[')[0]] ??= []).push([name, value]);
        return Object.fromEntries(Object.entries(fields).map(([name, rows]) => [name, JSON.stringify(rows)]));
    },
    later(event) {
        if (event?.target.type === 'file' && ! event.target.files.length) return;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), 700);
    },
    say(state, note) {
        this.state = state;
        this.note = note;
    },
    async save(extra = {}) {
        clearTimeout(this.timer);
        this.timer = 0;
        // Satu simpanan pada satu masa, supaya jawapan lama tidak mengatasi yang baharu.
        if (this.busy) return void (this.again = true);
        this.busy = true;
        this.say('', text.saving);
        const { form } = this;
        const data = new FormData(form);
        const files = [...form.querySelectorAll('[type=file]')].filter((input) => input.files.length);
        if (! (extra instanceof Event)) Object.entries(extra).forEach(([name, value]) => data.set(name, value));
        const now = this.fields();
        ['', ...Object.keys({ ...this.kept, ...now }).filter((name) => this.kept[name] !== now[name])].forEach((name) => data.append('changed[]', name));
        try {
            const reply = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
            const answer = await reply.json().catch(() => ({}));
            if (! reply.ok && reply.status !== 422) throw new Error(reply.status);
            this.mark(answer.errors ?? {});
            if (reply.ok) {
                this.kept = now;
                files.forEach((input) => { input.value = ''; });
                this.has = { photo: answer.photo, gift_qr: answer.gift_qr };
                this.fixed = answer.fixed;
                Object.entries(answer.summary).forEach(([part, line]) => { form.querySelector(`[data-ringkas=${part}]`).textContent = line; });
                this.say('', text.saved);
                this.refresh();
            } else {
                this.say('salah', text.wrong);
            }
        } catch {
            this.say('salah', text.lost);
        }
        this.busy = false;
        if (this.again) {
            this.again = false;
            this.save();
        }
    },
    mark(errors) {
        const { form } = this;
        form.querySelectorAll('[data-ralat]').forEach((line) => {
            const name = line.dataset.ralat;
            const found = Object.entries(errors).find(([field]) => field === name || field.startsWith(`${name}.`));
            line.textContent = found?.[1][0] ?? '';
            form.querySelectorAll(`[name="${name}"]`).forEach((input) => { found ? input.setAttribute('aria-invalid', 'true') : input.removeAttribute('aria-invalid'); });
        });
    },
    /** Muat semula kad tanpa hilang kedudukan skrol. */
    refresh() {
        const { frame } = this;
        if (! frame.offsetWidth) return;
        const top = frame.contentDocument?.querySelector('.kad-paper')?.scrollTop ?? 0;
        frame.addEventListener('load', () => { frame.contentDocument.querySelector('.kad-paper').scrollTop = top; }, { once: true });
        frame.contentWindow.location.reload();
    },
    addRow() {
        this.programme.push({ time: '', what: '', key: this.key++ });
    },
    drop(field) {
        this.save({ [`${field}_remove`]: 1 });
    },
    /** Gambar telefon biasanya besar, jadi ia dikecilkan di sini sebelum dihantar. */
    async shrink({ target }) {
        const [file] = target.files;
        if (! file) return;
        try {
            const image = await createImageBitmap(file);
            const scale = Math.min(1, 1400 / Math.max(image.width, image.height));
            const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(image.width * scale), height: Math.round(image.height * scale) });
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', .86));
            const box = new DataTransfer();
            box.items.add(new File([blob], 'gambar.jpg', { type: 'image/jpeg' }));
            target.files = box.files;
        } catch { /* Pelayan akan menerangkan jika fail ini bukan gambar. */ }
        this.save();
    },
    listen(url) {
        this.audio?.pause();
        if (this.heard === url) return void (this.heard = '');
        this.heard = url;
        this.audio = Object.assign(new Audio(url), { onended: () => { this.heard = ''; } });
        this.audio.play().catch(() => { this.heard = ''; });
    },
});

export const queue = () => ({
    online: false, sent: 0, timer: null,
    toggle() {
        this.online = ! this.online;
        clearInterval(this.timer);
        if (! this.online) return void (this.sent = 0);
        this.timer = setInterval(() => {
            if (++this.sent >= 3) clearInterval(this.timer);
        }, 550);
    },
});

export const copy = (text) => ({
    text, done: false,
    async run() {
        try {
            await navigator.clipboard.writeText(this.text);
        } catch {
            return;
        }
        this.done = true;
        setTimeout(() => { this.done = false; }, 1800);
    },
});

/** Paparan contoh sahaja. Tukar kepada elemen <audio> apabila rakaman sebenar tersedia. */
export const voice = (seconds) => ({
    playing: false, progress: 0, frame: 0,
    get clock() {
        return '0:' + String(Math.ceil(seconds * (1 - this.progress))).padStart(2, '0');
    },
    toggle() {
        this.playing = ! this.playing;
        cancelAnimationFrame(this.frame);
        if (! this.playing) return;
        let last = performance.now();
        const tick = (now) => {
            this.progress += (now - last) / 1000 / seconds;
            last = now;
            if (this.progress >= 1) {
                this.progress = 0;
                this.playing = false;
                return;
            }
            this.frame = requestAnimationFrame(tick);
        };
        this.frame = requestAnimationFrame(tick);
    },
});

export const buybar = () => ({
    on: false,
    init() {
        const hero = document.querySelector('[data-hero]');
        if (hero) new IntersectionObserver(([entry]) => { this.on = ! entry.isIntersecting; }).observe(hero);
    },
});

/** Butang bantuan terapung: dua pilihan, setiap satu ditunjuk oleh anak panah yang melukis dirinya. */
export const help = () => ({
    open: false,
    shut(back) {
        if (this.open && back) this.$refs.button.focus();
        this.open = false;
    },
});

/** Katalog kad: carian, tapisan dan susunan dalam pelayar. Tapisan disimpan di URL supaya boleh dikongsi. */
export const shop = () => ({
    find: '', theme: '', event: '', sort: '', camera: Boolean(basket.plan), count: 0,
    init() {
        const query = new URLSearchParams(location.search);
        const known = (ref, value) => [...this.$refs[ref].querySelectorAll('[value]')].some((option) => option.value === value) ? value : '';
        this.theme = known('themes', query.get('theme') ?? '');
        this.event = known('events', query.get('event') ?? '');
        this.find = query.get('find') ?? '';
        // Pakej yang dipilih di laman utama. Butang pada senarai harga membuka katalog dengan ?package=.
        if (query.get('package')) {
            basket.plan = query.get('package');
            this.camera = true;
        }
        this.tiles = [...this.$refs.grid.children];
        this.faces = new Map(this.tiles.map((tile) => [tile, { '': this.read(tile), ...JSON.parse(tile.dataset.faces) }]));
        this.$watch('camera', (on) => { basket.plan = on ? 'basic' : ''; });
        this.$watch('sort', () => this.arrange());
        this.$watch('event', (event) => { basket.event = event; this.arrange(); });
        basket.event = this.event;
        this.arrange();
        ['find', 'theme', 'event'].forEach((name) => this.$watch(name, () => this.filter()));
        this.filter();
    },
    filter() {
        const words = this.find.toLowerCase().split(/\s+/).filter(Boolean);
        this.count = this.tiles.filter((tile) => {
            const { words: text, theme } = tile.dataset;
            const face = this.faces.get(tile)[this.event];
            tile.hidden = ! (face && words.every((word) => text.includes(word)) && (! this.theme || theme === this.theme));
            if (face) this.write(tile, face);
            return ! tile.hidden;
        }).length;
        const query = new URLSearchParams(Object.entries({ find: this.find.trim(), theme: this.theme, event: this.event }).filter(([, value]) => value)).toString();
        try { history.replaceState(null, '', location.pathname + (query ? `?${query}` : '')); } catch { /* Tidak dibenarkan dalam sesetengah bingkai. */ }
    },
    /** Bahagian muka depan yang bertukar mengikut majlis yang ditapis, contohnya "Khatam Quran". */
    parts(tile) {
        return ['small', 'h3', 'p', '.kad-photo img'].map((part) => tile.querySelector(`.kad-cover ${part}`));
    },
    read(tile) {
        const [kind, name, date, photo] = this.parts(tile);
        return { kind: kind.textContent, name: name.textContent, date: date.textContent, ...(photo && { image: photo.src, focus: photo.style.objectPosition }) };
    },
    write(tile, face) {
        const [kind, name, date, photo] = this.parts(tile);
        kind.textContent = face.kind;
        name.textContent = face.name;
        date.textContent = face.date;
        if (! photo) return;
        if (photo.src !== face.image) photo.src = face.image;
        photo.style.objectPosition = face.focus;
    },
    arrange() {
        const way = { murah: 1, mahal: -1 }[this.sort];
        const price = (tile) => Number(tile.dataset.price);
        const main = (tile) => Number(Boolean(this.faces.get(tile)[this.event]?.main));
        this.$refs.grid.append(...[...this.tiles].sort((a, b) => (way ? way * (price(a) - price(b)) : main(b) - main(a))));
    },
    reset() {
        this.find = this.theme = this.event = '';
    },
});

/**
 * Harga kad dan kamera. Kad percuma apabila kamera diambil. Diskaun kod promo dikira oleh pelayan bagi setiap
 * pilihan, jadi ia terus betul apabila pakej ditukar. Pelayan mengiranya sekali lagi semasa tempahan dibuat.
 */
export const offer = (price, plans, promo = {}) => ({
    price, plans, code: promo.code ?? '', options: null, said: promo.note ?? '', busy: false, plan: basket.plan in plans ? basket.plan : '',
    get camera() {
        return Boolean(this.plan);
    },
    get cost() {
        return this.plan ? 0 : this.price;
    },
    get total() {
        return this.cost + (this.plans[this.plan] ?? 0) - this.off / 100;
    },
    get off() {
        return this.options?.[this.plan].off ?? 0;
    },
    get note() {
        return this.options?.[this.plan].note ?? this.said;
    },
    get wrong() {
        return Boolean(this.note) && ! this.off;
    },
    money(ringgit) {
        return Number.isInteger(ringgit) ? ringgit : ringgit.toFixed(2);
    },
    init() {
        this.$watch('plan', (plan) => { basket.plan = plan; });
    },
    forget() {
        this.options = null;
        this.said = '';
    },
    async check() {
        const code = this.code;

        if (this.busy || ! code.trim()) return;

        this.busy = true;

        try {
            const reply = await fetch(promo.url, { method: 'POST', body: new FormData(this.$root), headers: { Accept: 'application/json' } });

            if (! reply.ok) throw new Error(reply.status);

            const { options } = await reply.json();

            // Kod yang ditaip semula sementara menunggu perlu disemak semula.
            if (code === this.code) this.options = options;
        } catch {
            this.forget();
            this.said = promo.retry;
        } finally {
            this.busy = false;
        }
    },
});

/**
 * Kad yang sama seperti kad(), tetapi diisi oleh pelanggan. Nama, tarikh dan tempat terus muncul semasa ditaip.
 * Pemecahan nama di sini mesti sama dengan CardCatalog::personal().
 */
export const order = (cards, first, own) => Object.defineProperties(kad(Object.values(cards)), Object.getOwnPropertyDescriptors({
    cards, at: own.type || (basket.event in cards ? basket.event : first), names: own.name, day: own.date, time: own.time, venue: own.venue,
    get card() {
        const card = this.cards[this.at];
        const name = this.names.trim();
        const join = name.match(/\s+(?:&|dan|and|与)\s+/i);
        const couple = join ? [name.slice(0, join.index), name.slice(join.index + join[0].length)] : [name];
        const at = this.day && `${this.day}T${this.time || '11:00'}:00+08:00`;
        const date = at && new Date(at);

        return {
            ...card,
            ...(name && { name, stacked: couple.join('\n&\n'), initials: couple.map((part) => part[0].toUpperCase()).join(' & ') }),
            ...(date && ! Number.isNaN(date.getTime()) && { at, date: date.toLocaleDateString(document.documentElement.lang, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Kuala_Lumpur' }) }),
            ...(this.venue.trim() && { venue: this.venue.trim(), place: '' }),
        };
    },
}));

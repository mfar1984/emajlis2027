import { calm } from './motion';

/** Tab lama dalam pautan daripada halaman lain. */
const MOVED = { when: 'names' };

/** Bahagian kad yang ditunjukkan apabila satu alat dibuka. Yang tiada di sini menunjukkan muka depan. */
const SHOWS = { open: 'closed', seal: 'closed', colour: 'inside', invite: 'inside', programme: 'inside', gallery: 'inside', wishes: 'inside', place: 'inside', show: 'inside' };

/** Pilihan yang boleh dilihat serta-merta semasa ditarik, sebelum ia disimpan. */
const LIVE = {
    paper: '--k-paper', ink: '--k-ink', button: '--k-button', door: '--k-door', cover: '--k-cover', back_colour: '--l-warna', seal_colour: '--e-isi',
    back_y: ['--l-y', (value) => `${value}%`], back_zoom: '--l-besar', back_fade: ['--l-pudar', (value) => value / 100],
};

const WIDTH = 390;
const HEIGHT = 800;

const same = (one, two) => JSON.stringify(one) === JSON.stringify(two);

/** Gambar telefon biasanya besar, jadi ia dikecilkan di sini sebelum dihantar. */
const shrink = async (file) => {
    const image = await createImageBitmap(file);
    const scale = Math.min(1, 1480 / Math.max(image.width, image.height));
    const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(image.width * scale), height: Math.round(image.height * scale) });
    const pen = canvas.getContext('2d');
    // JPEG tiada bahagian lutsinar, dan tanpa ini ia menjadi hitam.
    pen.fillStyle = '#fff';
    pen.fillRect(0, 0, canvas.width, canvas.height);
    pen.drawImage(image, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', .86));
    return new File([blob], 'gambar.jpg', { type: 'image/jpeg' });
};

/**
 * Studio kad: alat di kiri, kad sebenar di sebelahnya. Setiap perubahan disimpan sendiri, kemudian bahagian kad yang berubah
 * diganti di tempatnya, supaya bunga dan kelopak tidak bermula semula setiap kali.
 */
export default ({ now, look, blank, groups, designs, programme, gift, card, once, text, ...rest }) => {
    // Elemen dan dokumen tidak perlu dipantau oleh Alpine.
    let form, frame, drawn = null, timer = 0, keyed = '', kept = {}, keptLook = {}, current = '', audio = null, turn = 0;

    return {
        ...rest, ...now, look, programme: programme.map((row, key) => ({ ...row, key })), key: programme.length,
        gift, card, tab: 'design', show: 'front', state: '', note: '', names: '', heard: '', sending: '', bad: [], past: [], ahead: [], busy: false, again: false, replay: false, queue: [],

        init() {
            form = this.$root;
            frame = this.$refs.card;
            const asked = location.hash.slice(1);
            this.names = form.elements.name.value.trim() || 'Aa';
            keptLook = this.plain();
            // Selepas baris aturcara dilukis, simpan keadaan asal untuk mengenal medan yang diubah di sini.
            this.$nextTick(() => {
                kept = this.fields();
                current = this.snap();
                this.go(document.getElementById(MOVED[asked] ?? asked)?.matches('.d-alat') ? MOVED[asked] ?? asked : 'design');
            });
            frame.addEventListener('load', () => this.wire());
            if (frame.contentDocument?.readyState === 'complete' && frame.contentDocument.querySelector('.jemput')) this.wire();
            new ResizeObserver(([{ contentRect: box }]) => this.$refs.stage.style.setProperty('--skala', Math.min(1.05, box.width / WIDTH, box.height / HEIGHT))).observe(this.$refs.stage);
            addEventListener('hashchange', () => { const id = location.hash.slice(1); if (document.getElementById(id)?.matches('.d-alat')) this.go(id); });
            addEventListener('beforeunload', (event) => { if (timer || this.busy || this.state === 'salah') event.preventDefault(); });
        },

        get design() { return designs[this.card]; },
        /** Adegan 3D rekaan itu, kecuali tuan rumah memakai latar sendiri. */
        get scene() { return Boolean(this.design?.scene && ! this.look.back); },
        /** Bukaan dan butang asal rekaan. Tanpa adegan 3D, bentuk biasa mengambil tempatnya, sama seperti CardLook::PLAIN. */
        get original() {
            const { opening, seal } = this.design ?? {};
            return { opening: opening === 'adegan' && ! this.scene ? 'pintu' : opening, seal: seal === 'adegan' && ! this.scene ? 'lilin' : seal };
        },
        get opening() { return this.look.opening ?? this.original.opening; },
        get seal() { return this.look.seal ?? this.original.seal; },
        get mark() { return this.look.mark === 'huruf' ? null : this.look.mark ?? this.design?.mark; },
        get sealed() { return this.look.seal_colour ?? this.design?.seal_colour; },
        get pattern() { return this.look.motif === 'none' ? 'corak-tiada' : `corak-${this.look.motif ?? this.card}`; },
        plain() { return JSON.parse(JSON.stringify(this.look)); },

        // Alat dan kad

        go(tab) {
            this.tab = tab;
            this.$nextTick(() => {
                this.$refs.panel.scrollTop = 0;
                const link = form.querySelector('.d-rel [aria-current]');
                const bar = link?.parentElement;
                if (bar) bar.scrollTo({ left: link.offsetLeft - (bar.clientWidth - link.offsetWidth) / 2, top: bar.scrollHeight > bar.clientHeight ? link.offsetTop - bar.clientHeight / 2 : 0, behavior: calm() ? 'auto' : 'smooth' });
            });
            const show = SHOWS[tab] ?? 'front';
            if (show !== this.show) this.view(show);
            if (show === 'inside' && tab !== 'colour') this.tell({ to: tab });
        },
        view(show) {
            // Kad tanpa penutup tidak pernah tertutup.
            show = show === 'closed' && this.opening === 'terus' ? 'front' : show;
            this.show = show;
            this.tell({ show });
        },
        play() {
            this.show = this.show === 'inside' ? 'front' : this.show;
            this.tell({ play: this.show === 'closed' ? 'again' : 'once' });
        },
        tell(detail) {
            const page = frame.contentWindow;
            if (page?.CustomEvent) page.dispatchEvent(new page.CustomEvent('studio', { detail }));
        },
        /** Kad baru dimuatkan: pulangkan keadaannya, dan buka alat apabila bahagiannya ditekan. */
        async wire() {
            const page = frame.contentDocument;
            if (! page?.querySelector('.jemput')) return;
            drawn = null;
            page.addEventListener('click', (event) => this.touch(event), true);
            setTimeout(() => {
                this.tell({ show: this.show });
                if (this.show === 'inside' && SHOWS[this.tab]) this.tell({ to: this.tab });
            }, 60);
            drawn = await this.fetchCard();
        },
        touch(event) {
            const { target } = event;
            if (target.closest('.kad-selak button')) return;
            const link = target.closest('a, .kad-seal, .kad-dock');
            if (link) {
                event.preventDefault();
                event.stopPropagation();
            }
            const seal = target.closest('.kad-seal');
            const part = seal ? (target.closest('.kad-seal > *') ? 'seal' : 'open')
                : target.closest('.kad-cover h3') ? 'font'
                : target.closest('.kad-words, .kad-cover > :is(small, p)') ? 'names'
                : target.closest('.kad-photo') ? 'design'
                : target.closest('.kad-cover') ? 'back'
                : target.closest('[data-edit]')?.dataset.edit;
            if (! part) return;
            const { show } = this;
            this.tab = part;
            this.show = show;
            this.$nextTick(() => { this.$refs.panel.scrollTop = 0; });
        },
        async fetchCard() {
            try {
                const reply = await fetch(frame.getAttribute('src'), { headers: { Accept: 'text/html' } });
                return reply.ok ? new DOMParser().parseFromString(await reply.text(), 'text/html') : null;
            } catch {
                return null;
            }
        },
        /** Ganti hanya bahagian yang berubah. Rekaan atau susunan lain memuat semula seluruh kad. */
        async refresh() {
            const mine = ++turn;
            const before = drawn;
            const fresh = await this.fetchCard();
            if (mine !== turn || ! fresh) return;
            const page = frame.contentDocument;
            const parts = (doc) => [...doc.querySelectorAll('[data-p]')];
            const shape = (doc) => [doc.documentElement.lang, doc.body.dataset.design, ...parts(doc).map((part) => part.dataset.p)].join();
            if (! before || ! page?.querySelector('.jemput') || shape(before) !== shape(fresh)) return void frame.contentWindow.location.reload();
            page.body.setAttribute('style', fresh.body.getAttribute('style') ?? '');
            const [main, wanted] = [page, fresh].map((doc) => doc.querySelector('.jemput'));
            ['data-bukaan', 'data-pisah', 'data-latar', 'data-semua', 'data-tanpa-jatuh'].forEach((name) => { wanted.hasAttribute(name) ? main.setAttribute(name, wanted.getAttribute(name)) : main.removeAttribute(name); });
            this.tell({ card: JSON.parse(fresh.getElementById('isi-kad').textContent) });
            const olds = parts(before);
            const news = parts(fresh);
            parts(page).forEach((part, i) => { if (olds[i].outerHTML !== news[i].outerHTML) part.replaceWith(page.importNode(news[i], true)); });
            drawn = fresh;
            // Bahagian yang baru muncul, contohnya galeri selepas gambar pertama, terus ditunjukkan.
            if (this.show === 'inside' && ! before.querySelector(`section[data-edit=${this.tab}]`)) this.$nextTick(() => this.tell({ to: this.tab }));
        },

        // Pilihan rupa

        set(name, value) {
            // Warna nama yang dipilih untuk latar lama jarang sesuai dengan latar baharu.
            if (name === 'back' && value !== this.look.back) this.look.cover = null;
            this.look[name] = value;
            this.later(null, true);
        },
        tint(name, value) {
            const live = LIVE[name];
            if (! live) return;
            const [property, shape] = Array.isArray(live) ? live : [live, (each) => each];
            frame.contentDocument?.body.style.setProperty(property, shape(value));
        },
        paint(palette) {
            Object.assign(this.look, { palette, paper: null, ink: null, button: null, door: null, cover: null });
            this.later(null, true);
        },
        opens(opening) {
            this.set('opening', opening === this.original.opening ? null : opening);
            this.show = this.opening === 'terus' ? 'front' : 'closed';
            this.replay = true;
        },
        write(verse) {
            Object.assign(this.look, this.verses[verse]);
            this.later(null, true);
        },
        mend() {
            Object.assign(this.look, this.fix);
            this.later(null, true);
        },
        touched(group) {
            return (group ? groups[group] : Object.values(groups).flat()).some((name) => ! same(this.look[name], blank[name]));
        },
        reset(group) {
            (group ? groups[group] : Object.values(groups).flat()).forEach((name) => { this.look[name] = blank[name]; });
            this.later(null, true);
            if (! group) this.say('', text.reset);
        },
        dark(colour) {
            const [red, green, blue] = [1, 3, 5].map((at) => parseInt(colour.slice(at, at + 2), 16));
            return red * .3 + green * .59 + blue * .11 < 150;
        },

        // Batal dan buat semula. Gambar, lokasi dan rekaan yang dikunci selepas dipilih tidak termasuk.

        inputs() {
            return [...form.elements].filter((input) => input.name && ! ['hidden', 'file', 'button', 'submit'].includes(input.type) && ! input.name.startsWith('programme') && ! (once && input.name === 'card'));
        },
        snap() {
            return JSON.stringify([this.plain(), this.programme.map(({ time, what }) => [time, what]), this.inputs().map((input) => (['radio', 'checkbox'].includes(input.type) ? input.checked : input.value))]);
        },
        /** Menaip dalam satu medan dikira sebagai satu langkah. */
        record(from) {
            const next = this.snap();
            if (next === current) return;
            if (! from || from !== keyed) {
                this.past.push(current);
                if (this.past.length > 60) this.past.shift();
            }
            keyed = from;
            this.ahead = [];
            current = next;
        },
        step(from, to) {
            if (! from.length) return;
            to.push(current);
            const [look, rows, values] = JSON.parse(from.pop());
            Object.assign(this.look, look);
            this.programme = rows.map(([time, what]) => ({ time, what, key: this.key++ }));
            this.inputs().forEach((input, i) => {
                const property = ['radio', 'checkbox'].includes(input.type) ? 'checked' : 'value';
                if (input[property] === values[i]) return;
                input[property] = values[i];
                if (property === 'value' || values[i] || input.type === 'checkbox') ['input', 'change'].forEach((type) => input.dispatchEvent(new Event(type)));
            });
            keyed = '';
            // Ditetapkan serta-merta, supaya peristiwa yang menyusul tidak dikira sebagai langkah baharu.
            current = this.snap();
            this.$nextTick(() => {
                current = this.snap();
                this.names = form.elements.name.value.trim() || 'Aa';
                this.wait(150);
            });
        },
        undo() { this.step(this.past, this.ahead); },
        redo() { this.step(this.ahead, this.past); },
        keys(event) {
            if (! (event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== 'z' || event.target.matches('textarea, input:not([type=range], [type=color], [type=checkbox], [type=radio])')) return;
            event.preventDefault();
            event.shiftKey ? this.redo() : this.undo();
        },

        // Simpan

        /** Nilai setiap medan. Baris aturcara dikira sebagai satu medan, dan gambar dihantar berasingan. */
        fields() {
            const fields = {};
            for (const [name, value] of new FormData(form)) if (typeof value === 'string') (fields[name.split('[')[0]] ??= []).push([name, value]);
            return Object.fromEntries(Object.entries(fields).map(([name, rows]) => [name, JSON.stringify(rows)]));
        },
        later(event, quick = false) {
            const target = event?.target;
            this.names = form.elements.name.value.trim() || 'Aa';
            // Radio dan suis Alpine selesai dikemas kini dahulu.
            this.$nextTick(() => this.record(target?.matches?.('input, textarea') && ! ['radio', 'checkbox'].includes(target.type) ? target : ''));
            this.wait(quick || ['radio', 'checkbox'].includes(target?.type) ? 150 : 700);
        },
        wait(ms) {
            clearTimeout(timer);
            timer = setTimeout(() => this.save(), ms);
        },
        say(state, note) {
            this.state = state;
            this.note = note;
        },
        /** Satu simpanan pada satu masa, supaya jawapan lama tidak mengatasi yang baharu. */
        async save(extra) {
            clearTimeout(timer);
            timer = 0;
            if (extra) this.queue.push(extra);
            if (this.busy) return void (this.again = true);
            this.busy = true;
            do {
                this.again = false;
                await this.send(this.queue.shift());
            } while (this.again || this.queue.length);
            this.busy = false;
        },
        async send(extra = {}) {
            this.say('', text.saving);
            const data = new FormData(form);
            const fields = this.fields();
            const chosen = this.plain();
            const changes = Object.fromEntries(Object.entries(chosen).filter(([name, value]) => ! same(value, keptLook[name])));
            if (Object.keys(changes).length) data.set('look', JSON.stringify(changes));
            Object.entries(extra).forEach(([name, value]) => (Array.isArray(value) ? value.forEach((each) => data.append(`${name}[]`, each)) : data.set(name, value)));
            ['', ...Object.keys({ ...kept, ...fields }).filter((name) => kept[name] !== fields[name])].forEach((name) => data.append('changed[]', name));
            try {
                const reply = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
                const answer = await reply.json().catch(() => ({}));
                if (! reply.ok && reply.status !== 422) throw new Error(reply.status);
                this.mark(answer.errors ?? {});
                if (! reply.ok) return void this.say('salah', text.wrong);
                kept = fields;
                keptLook = chosen;
                Object.assign(this, answer);
                this.say('', text.saved);
                await this.refresh();
                if (this.replay) {
                    this.replay = false;
                    this.play();
                }
            } catch {
                this.say('salah', text.lost);
            }
        },
        mark(errors) {
            this.bad = [];
            form.querySelectorAll('[data-ralat]').forEach((line) => {
                const name = line.dataset.ralat;
                const found = Object.entries(errors).find(([field]) => field === name || field.startsWith(`${name}.`));
                line.textContent = found?.[1][0] ?? '';
                if (found) this.bad.push(line.closest('.d-alat').id);
                form.querySelectorAll(`[name="${name}"]`).forEach((input) => { found ? input.setAttribute('aria-invalid', 'true') : input.removeAttribute('aria-invalid'); });
            });
        },

        // Gambar, atur cara, ucapan dan lagu

        async upload(name, input) {
            const line = form.querySelector(`[data-ralat="${name}"]`);
            const room = name === 'gallery_file' ? this.most - this.gallery.length : 1;
            const files = [...input.files];
            input.value = '';
            if (! files.length) return;
            line.textContent = files.length > room ? text.full : '';
            this.sending = name;
            for (const file of files.slice(0, room)) {
                try {
                    const small = await shrink(file);
                    if (name === 'back_file') Object.assign(this.look, { back: 'photo', cover: null, back_y: 50, back_zoom: 1, back_fade: 50 });
                    if (name === 'seal_file') this.look.seal = 'gambar';
                    await this.save({ [name]: small });
                } catch {
                    line.textContent = text.unreadable;
                }
            }
            this.record('');
            this.sending = '';
        },
        forward(i) {
            [this.gallery[i - 1], this.gallery[i]] = [this.gallery[i], this.gallery[i - 1]];
            this.save({ gallery_order: this.gallery.map((photo) => photo.id) });
        },
        addRow() {
            this.programme.push({ time: '', what: '', key: this.key++ });
            this.$nextTick(() => [...form.querySelectorAll('.d-at input[type=time]')].at(-1).focus());
        },
        async hide(wish) {
            const data = new FormData();
            data.set('_token', form.elements._token.value);
            data.set('id', wish.id);
            data.set('hide', wish.hidden ? 0 : 1);
            try {
                const reply = await fetch(this.wishUrl, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
                if (! reply.ok) throw new Error(reply.status);
                wish.hidden = (await reply.json()).hidden;
                this.say('', text.saved);
                this.refresh();
            } catch {
                this.say('salah', text.lost);
            }
        },
        listen(url) {
            audio?.pause();
            if (this.heard === url) return void (this.heard = '');
            this.heard = url;
            audio = Object.assign(new Audio(url), { onended: () => { this.heard = ''; } });
            audio.play().catch(() => { this.heard = ''; });
        },
    };
};
